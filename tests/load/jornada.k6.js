// ============================================================================
// Prueba de carga — jornada electoral PREP (Fase 5/6, gates 5 y 6)
// ============================================================================
//
// Simula la jornada del 6-jun-2027:
//   - ciudadanía/medios consultando el portal y la API pública (picos de
//     consulta durante y después de cada corte);
//   - difusores oficiales consumiendo la API v1;
//   - CATD/escáneres ingesta de imágenes (rate limit 30/min por token).
//
// Ejecución (requiere k6 >= 0.50 y ambiente QA IEM — NO ejecutar contra
// desarrollo ni contra datos reales):
//
//   k6 run tests/load/jornada.k6.js \
//     -e BASE_URL=https://prep.qa.iem.local \
//     -e TOKEN_INGESTA=<token de servicio> \
//     -e CLAVE_ACTA=<clave de acta del catálogo QA>
//
// Criterios de aceptación sugeridos (Gate 5/6):
//   - tasa de error HTTP < 1%
//   - p(95) < 800 ms en lectura pública
//   - los cortes se generan cada 20 min sin degradar la lectura (≥3/hora, PTO)
//
// ADVERTENCIA: datos de prueba sintéticos; pruebas de carga contra producción
// requieren autorización escrita del IEM (RD-088/RD-090).
// ============================================================================

import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const TOKEN_INGESTA = __ENV.TOKEN_INGESTA || '';
const CLAVE_ACTA = __ENV.CLAVE_ACTA || '';

export const options = {
    scenarios: {
        // Ciudadanía: portada + resultados + actas (patrón de picos).
        publico_portal: {
            executor: 'ramping-arrival-rate',
            startRate: 20,
            timeUnit: '1s',
            preAllocatedVUs: 50,
            maxVUs: 300,
            stages: [
                { target: 120, duration: '5m' }, // antes del corte
                { target: 300, duration: '2m' }, // pico al publicarse el corte
                { target: 120, duration: '10m' }, // meseta
                { target: 200, duration: '1m' }, // segundo corte
                { target: 60, duration: '10m' }, // baja
            ],
            exec: 'portalPublico',
        },
        // Difusores oficiales: API v1 sostenida.
        api_difusores: {
            executor: 'constant-vus',
            vus: 20,
            duration: '30m',
            exec: 'apiDifusores',
        },
        // CATD/escáneres: ingesta de imágenes (bajo el rate limit de 30/min).
        ingesta_catt: {
            executor: 'constant-arrival-rate',
            rate: 10,
            timeUnit: '1m',
            duration: '30m',
            preAllocatedVUs: 20,
            exec: 'ingestaCatd',
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'],
        'http_req_duration{scenario:publico_portal}': ['p(95)<800'],
        'http_req_duration{scenario:api_difusores}': ['p(95)<800'],
    },
};

export function portalPublico() {
    const portada = http.get(`${BASE_URL}/portal`);
    check(portada, {
        'portal 200': (r) => r.status === 200,
        'portal con cabeceras de seguridad': (r) => r.headers['X-Content-Type-Options'] === 'nosniff',
    });

    const resultados = http.get(`${BASE_URL}/portal/elecciones/GUB/resultados`);
    check(resultados, { 'resultados 200': (r) => r.status === 200 });

    sleep(Math.random() * 3);
}

export function apiDifusores() {
    const elecciones = http.get(`${BASE_URL}/api/v1/elecciones`);
    check(elecciones, {
        'api elecciones 200': (r) => r.status === 200,
        'api con rate limit': (r) => r.headers['X-RateLimit-Limit'] !== undefined,
    });

    const resumen = http.get(`${BASE_URL}/api/v1/elecciones/GUB/cortes`);
    check(resumen, { 'api cortes 200': (r) => r.status === 200 });

    if (CLAVE_ACTA !== '') {
        const acta = http.get(`${BASE_URL}/api/v1/elecciones/GUB/actas/${CLAVE_ACTA}`);
        check(acta, { 'api acta 200': (r) => r.status === 200 || r.status === 404 });
    }

    sleep(2);
}

export function ingestaCatd() {
    if (TOKEN_INGESTA === '' || CLAVE_ACTA === '') {
        sleep(6);

        return;
    }

    // Imagen 1x1 PNG de prueba (sintética; RD-059). El hash declarado debe
    // corresponder al contenido o la ingesta la rechaza (422) — en carga se
    // espera que el ambiente QA tenga actas que acepten la versión.
    const png =
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    const params = {
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            Authorization: `Bearer ${TOKEN_INGESTA}`,
        },
    };

    const payload = JSON.stringify({
        clave_acta: CLAVE_ACTA,
        origen: 'CATD',
        mime: 'image/png',
        hash_sha256: '', // la carga de estrés no valida integridad: se espera 422
        imagen_base64: png,
    });

    const res = http.post(`${BASE_URL}/api/ingesta/imagenes`, payload, params);
    check(res, {
        'ingesta responde (200/201/422)': (r) => [200, 201, 422].includes(r.status),
    });

    sleep(5);
}