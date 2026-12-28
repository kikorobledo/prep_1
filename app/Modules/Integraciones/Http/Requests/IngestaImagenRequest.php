<?php

namespace App\Modules\Integraciones\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validación en servidor de la ingesta de imágenes (RD-011): esquemas
 * explícitos, nunca se confía en el cliente. El MIME declarado se compara
 * contra la allowlist, pero el servidor SIEMPRE recalcula el MIME real con
 * finfo y el hash SHA-256 (la integridad no depende del cliente).
 */
class IngestaImagenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // la autenticación/ability la resuelve auth:sanctum + controlador
    }

    protected function prepareForValidation(): void
    {
        // Normalización mínima: trim de claves.
        $this->merge([
            'clave_acta' => is_string($this->input('clave_acta')) ? trim($this->input('clave_acta')) : $this->input('clave_acta'),
            'origen' => is_string($this->input('origen')) ? trim($this->input('origen')) : $this->input('origen'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'clave_acta' => ['required', 'string', 'max:64', Rule::exists('oltp_actas', 'clave_acta')],
            'origen' => ['required', 'string', Rule::in((array) config('prep.ingesta.origenes_permitidos'))],
            'mime' => ['required', 'string', Rule::in((array) config('prep.imagenes_actas.mimes_permitidos'))],
            'hash_sha256' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'],
            'version' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'imagen_base64' => ['required', 'string'],
            'calidad' => ['nullable', 'integer', 'min:1', 'max:5'],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $base64 = (string) $this->input('imagen_base64');

                // Base64 estricto y contenido no vacío.
                $decoded = base64_decode($base64, true);

                if ($decoded === false || $decoded === '') {
                    $validator->errors()->add('imagen_base64', 'La imagen no es un base64 válido.');

                    return;
                }

                $maxBytes = (int) config('prep.ingesta.max_bytes', 20 * 1024 * 1024);

                if (strlen($decoded) > $maxBytes) {
                    $validator->errors()->add('imagen_base64', 'La imagen excede el tamaño máximo permitido.');
                }
            },
        ];
    }

    /**
     * Contenido decodificado (listo para verificación de hash e ingesta).
     */
    public function contenido(): string
    {
        return (string) base64_decode((string) $this->input('imagen_base64'), true);
    }
}
