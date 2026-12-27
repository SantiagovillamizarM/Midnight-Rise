{{-- Foto de la cuenta (la que subió, la de Google si entró con Google) o la inicial del nombre --}}
<span class="avatar" aria-hidden="true" data-avatar>
    <b>{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</b>
    @if ($foto = auth()->user()->fotoUrl())
        <img src="{{ $foto }}" alt="" referrerpolicy="no-referrer" loading="lazy" onerror="this.remove()">
    @endif
</span>
