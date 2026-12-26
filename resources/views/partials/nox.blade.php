{{-- Nox: la mascota de Midnight Rise. Estilo eléctrico y anguloso, solo blanco y negro. --}}
<svg class="nox {{ $clase ?? '' }}" viewBox="0 0 200 220" aria-hidden="true" focusable="false">
    {{-- Arcos eléctricos alrededor --}}
    <g class="nox-rayos" fill="none" stroke="#fff" stroke-width="1.6" stroke-linejoin="bevel" stroke-linecap="square">
        <polyline points="8,34 26,42 19,50 40,60"/>
        <polyline points="192,22 172,32 180,40 158,50"/>
        <polyline points="14,120 34,112 27,103 50,95"/>
        <polyline points="188,132 166,123 174,114 151,108"/>
        <polyline points="10,196 32,180 25,171 50,162"/>
        <polyline points="190,192 168,180 176,171 151,165"/>
    </g>

    <g class="nox-cabeza">
        {{-- Pelo: puntas como descargas --}}
        <g class="nox-pelo">
            <polygon fill="#fff" points="66,96 28,94 52,80 8,64 54,64 30,30 72,50 66,6 94,40 114,0 120,40 156,4 142,46 198,22 152,66 198,72 140,86 134,96 100,90"/>
            <path d="M82 62 L74 22 M106 58 L112 16 M124 62 L150 18 M68 70 L42 44 M140 70 L184 34 M138 80 L180 72 M62 84 L24 74" stroke="#000" stroke-width="2.2" stroke-linecap="square"/>
            <circle class="nox-luz" cx="66" cy="6" r="1.8" fill="#fff"/>
            <circle class="nox-luz" cx="198" cy="22" r="1.8" fill="#fff"/>
            <circle class="nox-luz" cx="8" cy="64" r="1.8" fill="#fff"/>
        </g>

        {{-- Máscara negra angulosa --}}
        <polygon points="71,78 129,78 136,99 119,128 100,140 81,128 64,99" fill="#050505" stroke="#fff" stroke-width="1.8" stroke-linejoin="miter"/>

        {{-- Ojos rasgados que brillan --}}
        <g class="nox-ojos" fill="#fff">
            <polygon points="75,95 95,100 91,107 78,103"/>
            <polygon points="125,95 105,100 109,107 122,103"/>
        </g>

        {{-- Sonrisa en zigzag (se mueve cuando habla) --}}
        <polyline class="nox-boca" points="86,117 90,122 94,117 98,122 102,117 106,122 110,117 114,122" fill="none" stroke="#fff" stroke-width="2" stroke-linejoin="miter"/>
    </g>

    {{-- Cuerpo delgado con un rayo en el pecho --}}
    <g class="nox-cuerpo">
        <polygon points="94,137 106,137 104,150 96,150" fill="#050505" stroke="#fff" stroke-width="1.4"/>
        <polygon points="44,176 51,180 37,200 56,209 53,216 27,202" fill="#050505" stroke="#fff" stroke-width="1.4" stroke-linejoin="miter"/>
        <polygon points="156,176 149,180 163,200 144,209 147,216 173,202" fill="#050505" stroke="#fff" stroke-width="1.4" stroke-linejoin="miter"/>
        <polygon points="54,160 96,148 104,148 146,160 160,176 138,172 112,214 100,220 88,214 62,172 40,176" fill="#050505" stroke="#fff" stroke-width="1.6" stroke-linejoin="miter"/>
        <polygon class="nox-emblema" points="107,156 92,184 101,184 96,206 114,176 105,176 113,156" fill="#fff"/>
    </g>
</svg>
