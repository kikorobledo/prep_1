{{--
    Badge de estado del acta (máquina de estados, Fase 2) con el color
    Flux correspondiente.
    Uso: @include('backoffice.partials.estado-acta', ['estado' => $acta->estado])
--}}
@php
    $color = match ($estado ?? null) {
        'esperada' => 'zinc',
        'acopiada' => 'cyan',
        'digitalizada' => 'teal',
        'capturada_1', 'capturada_2', 'capturada_3' => 'blue',
        'verificada' => 'teal',
        'en_validacion', 'inconsistencia' => 'amber',
        'contabilizada' => 'green',
        'no_contabilizada' => 'red',
        'fuera_catalogo' => 'orange',
        'publicada', 'empaquetada', 'archivada' => 'indigo',
        default => 'zinc',
    };
@endphp

<flux:badge :color="$color" size="sm">{{ $estado }}</flux:badge>
