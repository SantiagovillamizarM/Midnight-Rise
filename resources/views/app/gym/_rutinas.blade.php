{{-- Las rutinas de un grupo --}}
@php use App\Models\Routine; @endphp
@if ($lista->isEmpty())
    <div class="g-grupo-vacio">
        <p class="t-vacio">Aún no hay rutinas aquí.</p>
        <span>
            <a href="/app/gym/rutinas/pegar" class="boton" data-con-grupo><svg aria-hidden="true"><use href="#i-apunte"/></svg> Pegar</a>
            <a href="/app/gym/rutinas/nueva" class="boton" data-con-grupo><svg aria-hidden="true"><use href="#i-sumar"/></svg> Nueva</a>
        </span>
    </div>
@else
    <ul class="g-rutinas">
        @foreach ($lista as $rt)
            @php($principal = $rt->exercises->groupBy('muscle')->map->count()->sortDesc()->keys()->first() ?: 'otro')
            <li class="g-rutina" data-musculo="{{ $principal }}" data-id="{{ $rt->id }}">
                <label class="g-elegir"><input type="checkbox" value="{{ $rt->id }}" aria-label="Elegir {{ $rt->name }}" tabindex="-1"></label>
                <a href="/app/gym/rutinas/{{ $rt->id }}" class="g-rutina-info">
                    <span class="g-rutina-icono" aria-hidden="true"><svg><use href="#i-pesa"/></svg></span>
                    <span class="g-rutina-txt">
                        <strong>{{ $rt->name }}</strong>
                        <small>{{ $rt->exercises->count() }} ejercicios · {{ $rt->exercises->sum('pivot.sets') }} series @if ($rt->hora && $rt->days)· a las {{ $rt->horaTexto() }}@endif</small>
                        @include('app.gym._musculos', ['ejercicios' => $rt->exercises, 'leyenda' => false])
                    </span>
                    <span class="g-chips">
                        @forelse ($rt->days ?? [] as $d)
                            <span @class(['chip', 'hoy' => $activo && $d === $hoyDia])>{{ Routine::DIAS[$d] }}</span>
                        @empty
                            <span class="chip vacio">Sin día fijo</span>
                        @endforelse
                    </span>
                </a>
                @unless ($enCurso)
                    <form method="POST" action="/app/gym/entrenos" data-empezar>
                        @csrf
                        <input type="hidden" name="rutina" value="{{ $rt->id }}">
                        <button type="submit" class="g-play" aria-label="Empezar {{ $rt->name }}">
                            <svg aria-hidden="true"><use href="#i-play"/></svg>
                        </button>
                    </form>
                @endunless
            </li>
        @endforeach
    </ul>
@endif
