@if (session('exito'))
    <flux:callout color="green" icon="check-circle" heading="{{ __('Operación exitosa') }}">
        {{ session('exito') }}
    </flux:callout>
@endif

@if (session('error'))
    <flux:callout color="red" icon="exclamation-triangle" heading="{{ __('Atención') }}">
        {{ session('error') }}
    </flux:callout>
@endif

@if ($errors->any())
    <flux:callout color="red" icon="exclamation-circle" heading="{{ __('Se corrigieron los siguientes errores') }}">
        <ul class="list-inside list-disc text-sm">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </flux:callout>
@endif
