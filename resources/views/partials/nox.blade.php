{{-- Nox: la mascota de Midnight Rise (androide en blanco y negro). $id evita ids repetidos si sale dos veces. --}}
@php($id = $id ?? 'nox')
<svg class="nox {{ $clase ?? '' }}" viewBox="0 0 200 200" aria-hidden="true" focusable="false">
    <defs>
        <linearGradient id="{{ $id }}-piel" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#fbfbfb"/><stop offset=".7" stop-color="#e4e4e4"/><stop offset="1" stop-color="#bdbdbd"/>
        </linearGradient>
        <linearGradient id="{{ $id }}-visor" x1="0" y1="0" x2="1" y2="0">
            <stop offset="0" stop-color="#030303"/><stop offset=".5" stop-color="#1c1c1c"/><stop offset="1" stop-color="#030303"/>
        </linearGradient>
        <clipPath id="{{ $id }}-recorte"><path d="M52 82 L148 82 L142 106 L58 106 Z"/></clipPath>
    </defs>

    {{-- Hombros y cuello --}}
    <g class="nox-cuerpo">
        <path d="M26 200 L40 168 Q48 155 70 151 L130 151 Q152 155 160 168 L174 200 Z" fill="#0a0a0a" stroke="#fff" stroke-opacity=".55" stroke-width="1.5"/>
        <path d="M60 176 L78 160 M140 176 L122 160 M46 190 L58 182 M154 190 L142 182" stroke="#fff" stroke-opacity=".3" stroke-width="1.5"/>
        <path d="M85 136 L115 136 L111 157 L89 157 Z" fill="#161616"/>
        <path d="M90 142 H110 M91 148 H109" stroke="#fff" stroke-opacity=".25" stroke-width="1.2"/>
        <path d="M82 151 L100 178 L118 151" fill="none" stroke="#fff" stroke-width="2.2" stroke-linejoin="round"/>
        <circle class="nox-luz" cx="100" cy="188" r="2.6" fill="#fff"/>
    </g>

    <g class="nox-cabeza">
        {{-- Antena y módulos de las orejas --}}
        <path d="M156 84 L165 54" stroke="#cfcfcf" stroke-width="2.6" stroke-linecap="round"/>
        <circle class="nox-luz" cx="166" cy="51" r="3.4" fill="#fff" stroke="#0a0a0a" stroke-width="1.5"/>
        <rect x="37" y="78" width="12" height="30" rx="2.5" fill="#0a0a0a" stroke="#fff" stroke-opacity=".7" stroke-width="1.4"/>
        <rect x="151" y="78" width="12" height="30" rx="2.5" fill="#0a0a0a" stroke="#fff" stroke-opacity=".7" stroke-width="1.4"/>
        <rect class="nox-luz" x="41" y="85" width="4" height="12" rx="1" fill="#fff"/>
        <rect class="nox-luz" x="155" y="85" width="4" height="12" rx="1" fill="#fff"/>

        {{-- Cara: mandíbula cuadrada --}}
        <path d="M58 46 L142 46 L154 72 L150 120 L130 146 L100 154 L70 146 L50 120 L46 72 Z" fill="url(#{{ $id }}-piel)" stroke="#000" stroke-width="2.2" stroke-linejoin="round"/>
        {{-- Casco (como un corte rapado) --}}
        <path d="M48 74 L52 46 L76 29 L124 27 L148 42 L154 74 L142 61 L120 55 L82 55 L60 61 Z" fill="#0a0a0a" stroke="#fff" stroke-opacity=".75" stroke-width="1.6" stroke-linejoin="round"/>
        <path d="M88 29 L95 55 M100 28 L104 55" stroke="#fff" stroke-opacity=".8" stroke-width="1.6"/>
        <path d="M128 36 L142 48" stroke="#fff" stroke-opacity=".35" stroke-width="1.4"/>

        {{-- Visor con los ojos --}}
        <path d="M52 82 L148 82 L142 106 L58 106 Z" fill="url(#{{ $id }}-visor)" stroke="#000" stroke-width="2.2" stroke-linejoin="round"/>
        <g clip-path="url(#{{ $id }}-recorte)">
            <g class="nox-ojos">
                <path d="M69 89 L93 89 L90 98 L72 98 Z" fill="#fff"/>
                <path d="M107 89 L131 89 L128 98 L110 98 Z" fill="#fff"/>
            </g>
            <rect class="nox-brillo" x="30" y="78" width="10" height="32" fill="#fff" opacity=".16"/>
        </g>

        {{-- Detalles de la cara --}}
        <path d="M100 109 L96 123 L103 123" fill="none" stroke="#000" stroke-opacity=".45" stroke-width="1.6" stroke-linejoin="round"/>
        <path d="M59 109 L67 134 M141 109 L133 134" stroke="#000" stroke-opacity=".3" stroke-width="1.5"/>
        <path d="M62 114 H69 M62 118 H67 M138 114 H131 M138 118 H133" stroke="#000" stroke-opacity=".5" stroke-width="1.4"/>

        {{-- Boca: una rejilla que se mueve cuando habla --}}
        <g class="nox-boca" fill="#0a0a0a">
            <rect x="80" y="128" width="4.5" height="8" rx="1.2"/>
            <rect x="88" y="128" width="4.5" height="8" rx="1.2"/>
            <rect x="96" y="128" width="4.5" height="8" rx="1.2"/>
            <rect x="104" y="128" width="4.5" height="8" rx="1.2"/>
            <rect x="112" y="128" width="4.5" height="8" rx="1.2"/>
        </g>
    </g>
</svg>
