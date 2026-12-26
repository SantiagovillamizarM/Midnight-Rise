{{-- Nox: la mascota de Midnight Rise. Figura blanca y plana con contorno eléctrico.
     $vista = 'cara' recorta solo la cabeza (para el avatar chico). --}}
<svg class="nox {{ $clase ?? '' }}" viewBox="{{ ($vista ?? '') === 'cara' ? '42 4 116 128' : '0 0 200 220' }}" aria-hidden="true" focusable="false">
    {{-- Rayos detrás --}}
    <g class="nox-rayos">
        <polygon points="-22,26 16,84 1,87 30,136 -16,92 0,89"/>
        <polygon points="224,14 196,64 209,66 178,108 216,70 203,68"/>
        <polygon points="228,116 198,152 211,155 176,200 220,159 207,156"/>
        <polygon points="-26,148 14,170 -1,175 28,214 -18,181 -3,177"/>
    </g>

    <g class="nox-figura">
        {{-- Cuerpo --}}
        <g class="nox-cuerpo">
            <polygon class="nox-blanco" points="90,116 112,116 108,138 94,138"/>
            <polygon class="nox-blanco" points="50,148 94,134 108,134 150,146 142,176 132,220 72,220 62,176"/>
            <polygon class="nox-faceta nox-suave" points="104,154 146,150 140,170 112,167"/>
            <path d="M66 148 L100 156" stroke="#000" stroke-width="1.6" stroke-linecap="round"/>
            {{-- Brazo en jarra y brazo suelto --}}
            <polygon class="nox-blanco" points="50,148 62,156 60,178 44,196 74,204 72,212 30,202 28,194 44,170"/>
            <polygon class="nox-blanco nox-brazo" points="150,146 160,154 166,196 160,220 148,220 152,196 144,170"/>
            {{-- Sombra en V bajo la barbilla --}}
            <polygon points="91,122 111,119 100,142" fill="#000"/>
        </g>

        {{-- Cabeza y pelo (una sola forma) --}}
        <g class="nox-cabeza">
            <polygon class="nox-blanco" points="84,116 70,100 54,102 62,88 36,76 62,73 50,50 75,62 80,24 93,52 102,6 113,46 152,0 132,56 164,44 139,72 158,86 135,89 132,101 118,114 101,126"/>
            <polygon class="nox-faceta" points="88,60 104,10 106,54"/>
            <polygon class="nox-faceta" points="120,60 146,10 130,62"/>
            <g class="nox-ojos" fill="#000">
                <polygon points="75,87 96,95 93,100 79,94"/>
                <polygon points="127,87 106,95 109,100 123,94"/>
            </g>
            <path class="nox-boca" d="M79 103 Q101 115 124 101 L115 112 Q101 121 88 112 Z" fill="#000"/>
        </g>
    </g>
</svg>
