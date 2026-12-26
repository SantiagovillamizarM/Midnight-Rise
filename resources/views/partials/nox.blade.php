{{-- Nox: la mascota de Midnight Rise. Figura blanca, hombros anchos, ojos y boca negros, contorno eléctrico.
     Las expresiones son grupos .nox-cara (data-c); se elige una con data-exp en el <svg> (lo maneja nox-core.js).
     $vista = 'cara' recorta solo la cabeza. --}}
<svg class="nox {{ $clase ?? '' }}" data-exp="normal" viewBox="{{ ($vista ?? '') === 'cara' ? '52 -16 138 142' : '0 0 240 240' }}" aria-hidden="true" focusable="false">
    {{-- Rayos alrededor --}}
    <g class="nox-rayos">
        <polygon points="-6,30 30,84 16,87 44,136 0,92 16,89"/>
        <polygon points="246,14 218,64 231,66 200,108 238,70 225,68"/>
        <polygon points="250,120 222,154 235,157 202,204 244,161 231,158"/>
        <polygon points="-10,150 28,172 13,177 40,218 -2,183 13,179"/>
    </g>

    <g class="nox-figura" stroke="#000" stroke-width="2.2" stroke-linejoin="miter">
        {{-- Cuerpo atlético: trapecios, hombros anchos, pecho y cintura en V --}}
        <g class="nox-cuerpo">
            <polygon class="nox-blanco" points="106,116 134,116 138,146 102,146"/>
            {{-- Brazos (detrás del torso) --}}
            <polygon class="nox-blanco nox-brazo-i" points="26,160 12,184 4,222 8,240 30,240 32,218 44,192"/>
            <polygon class="nox-blanco nox-brazo-d" points="214,160 228,184 236,222 232,240 210,240 208,218 196,192"/>
            {{-- Torso --}}
            <polygon class="nox-blanco" points="104,140 66,146 24,158 12,182 34,186 46,178 80,240 160,240 194,178 206,186 228,182 216,158 174,146 136,140"/>
            {{-- Deltoides --}}
            <polygon class="nox-faceta" points="24,158 12,182 34,186 46,170" stroke-width="1.6"/>
            <polygon class="nox-faceta" points="216,158 228,182 206,186 194,170" stroke-width="1.6"/>
            {{-- Pecho y abdomen: planos sutiles y líneas finas --}}
            <polygon class="nox-suave" points="118,166 78,160 70,188 116,194" stroke="none"/>
            <polygon class="nox-suave" points="122,166 162,160 170,188 124,194" stroke="none"/>
            <g fill="none" stroke-width="1.6" stroke-linecap="round">
                <path d="M120 162 V204 M84 151 L114 157 M156 151 L126 157"/>
                <path d="M106 212 H134 M108 226 H132" stroke-opacity=".55"/>
            </g>
            <polygon points="110,122 131,119 120,143" fill="#000" stroke="none"/>
        </g>

        {{-- Cabeza y pelo (un poco más grande, crece desde la barbilla) --}}
        <g transform="translate(121 126) scale(1.15) translate(-121 -126)">
        <g class="nox-cabeza">
            <polygon class="nox-blanco" points="104,116 90,100 74,102 82,88 56,76 82,73 70,50 95,62 100,24 113,52 122,6 133,46 172,0 152,56 184,44 159,72 178,86 155,89 152,101 138,114 121,126"/>
            <g stroke="none">
                <polygon class="nox-faceta" points="108,60 124,10 126,54"/>
                <polygon class="nox-faceta" points="140,60 166,10 150,62"/>
            </g>
            <path d="M98 70 L80 58 M152 72 L172 60" fill="none" stroke-width="1.6"/>

            {{-- Expresiones (solo una visible a la vez) --}}
            <g stroke="none" fill="#000">
                <g class="nox-cara" data-c="normal">
                    <g class="nox-ojos"><polygon points="95,87 116,95 113,100 99,94"/><polygon points="147,87 126,95 129,100 143,94"/></g>
                    <path class="nox-boca" d="M99 103 Q121 115 144 101 L135 112 Q121 121 108 112 Z"/>
                </g>
                <g class="nox-cara" data-c="feliz">
                    <g class="nox-ojos"><polygon points="96,97 106,87 117,97 113,99 106,93 100,99"/><polygon points="125,97 136,87 146,97 142,99 136,93 129,99"/></g>
                    <path class="nox-boca" d="M97 102 L145 102 L137 116 L121 123 L105 116 Z"/>
                </g>
                <g class="nox-cara" data-c="curioso">
                    <g class="nox-ojos"><polygon points="97,85 115,92 111,102 99,96"/><polygon points="127,96 145,91 143,95 128,99"/></g>
                    <path class="nox-boca" d="M111 111 L130 106 L128 110 L113 114 Z"/>
                </g>
                <g class="nox-cara" data-c="pensativo">
                    <g class="nox-ojos"><polygon points="97,93 116,95 115,98 98,96"/><polygon points="145,93 126,95 127,98 144,96"/></g>
                    <path class="nox-boca" d="M108 111 L134 110 L134 113 L108 114 Z"/>
                </g>
                <g class="nox-cara" data-c="sorprendido">
                    <g class="nox-ojos"><polygon points="106,84 117,93 106,103 96,93"/><polygon points="136,84 146,93 136,103 126,93"/></g>
                    <path class="nox-boca" d="M115 108 L127 108 L130 118 L121 123 L112 118 Z"/>
                </g>
                <g class="nox-cara" data-c="travieso">
                    <g class="nox-ojos"><polygon points="96,92 117,94 114,98 99,97"/><polygon points="147,86 126,95 129,99 143,93"/></g>
                    <path class="nox-boca" d="M90 99 Q121 121 153 96 L141 113 Q121 127 102 113 Z"/>
                </g>
                <g class="nox-cara" data-c="enfadado">
                    <g class="nox-ojos"><polygon points="93,83 117,96 112,100 97,92"/><polygon points="149,83 125,96 130,100 145,92"/></g>
                    <polygon class="nox-boca" points="100,106 106,102 112,108 118,102 124,108 130,102 136,108 142,104 138,117 104,117"/>
                </g>
                <g class="nox-cara" data-c="energizado">
                    <g class="nox-ojos"><polygon points="94,86 117,95 113,101 98,94"/><polygon points="148,86 125,95 129,101 144,94"/></g>
                    <g class="nox-boca">
                        <path d="M97 102 L145 101 L139 115 L121 122 L103 115 Z"/>
                        <polyline points="101,105 107,111 113,105 119,111 125,105 131,111 137,105 142,108" fill="none" stroke="#fff" stroke-width="1.6"/>
                    </g>
                </g>
                <g class="nox-cara nox-cara-glitch" data-c="glitch">
                    <g class="nox-ojos">
                        <polygon points="95,87 116,95 113,100 99,94"/><polygon points="147,87 126,95 129,100 143,94"/>
                        <polygon class="nox-eco" points="99,86 120,94 117,99 103,93"/><polygon class="nox-eco" points="143,89 122,97 125,102 139,96"/>
                    </g>
                    <path class="nox-boca nox-corte-a" d="M99 103 Q121 115 144 101 L135 112 Q121 121 108 112 Z"/>
                    <rect class="nox-corte-b" x="96" y="106" width="52" height="3" fill="#fff"/>
                </g>
            </g>
        </g>
        </g>
    </g>
</svg>
