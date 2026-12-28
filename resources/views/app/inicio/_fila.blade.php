{{-- Una fila de la agenda de hoy ($f viene de App\Support\Inicio). inicio.js usa esta misma para las que agrega. --}}
<li @class(['in-fila', 'hecho' => $f['hecho'], 'atrasada' => $atrasada ?? false, 'en-curso' => $f['en_curso'] ?? false]) style="--c: {{ $f['color'] }}" data-tipo="{{ $f['tipo'] }}" data-titulo="{{ $f['titulo'] }}"
    @if ($f['hora']) data-hora="{{ $f['hora'] }}" @endif @if ($f['fin']) data-fin="{{ $f['fin'] }}" @endif>
    @isset($conHora)<time class="in-hora">{{ \App\Models\Event::hora12($f['hora']) }}</time>@endisset
    @if ($f['tipo'] === 'recordatorio')
        <button type="button" class="in-check" data-marcar="{{ $f['id'] }}" aria-pressed="{{ $f['hecho'] ? 'true' : 'false' }}" aria-label="Marcar como hecho: {{ $f['titulo'] }}"
                @if ($f['repite']) data-fecha="{{ $f['fecha'] }}" data-hora-real="{{ $f['hora_real'] }}" data-repite @endif><svg aria-hidden="true"><use href="#i-chulo"/></svg></button>
    @else
        <span class="in-ico"><svg aria-hidden="true"><use href="#i-{{ $f['icono'] }}"/></svg></span>
    @endif
    <a href="{{ $f['url'] }}" class="in-txt"><strong>{{ $f['titulo'] }}</strong>@if ($f['detalle'])<small>{{ $f['detalle'] }}</small>@endif</a>
</li>
