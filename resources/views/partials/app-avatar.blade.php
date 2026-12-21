{{-- Foto de la cuenta (la de Google si entró con Google) o la inicial del nombre --}}
<span class="avatar" aria-hidden="true">
    {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
    @if (auth()->user()->avatar)
        <img src="{{ auth()->user()->avatar }}" alt="" referrerpolicy="no-referrer" loading="lazy" onerror="this.remove()">
    @endif
</span>
