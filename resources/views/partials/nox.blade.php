{{-- Nox: la mascota de Midnight Rise (según la imagen de referencia del usuario).
     Figura blanca y plana: las partes se separan con huecos negros, facetas lila grisáceo y contorno azul eléctrico.
     Las expresiones son grupos .nox-cara (data-c); se elige una con data-exp en el <svg> (lo maneja nox-core.js).
     $vista = 'cara' recorta solo la cabeza. --}}
<svg class="nox {{ $clase ?? '' }}" data-exp="normal" viewBox="{{ ($vista ?? '') === 'cara' ? '48 -2 152 136' : '0 0 240 240' }}" aria-hidden="true" focusable="false">
    {{-- Rayos detrás --}}
    <g class="nox-rayos">
        <polygon points="6,26 46,98 19,90 42,142 37,141 12,96 36,103 3,29"/>
        <polygon points="189,84 192,118 230,106 206,160 207,152 223,113 188,123 186,86"/>
        <polygon points="20,156 48,186 26,190 50,228 44,227 20,194 40,190 17,158"/>
        <polygon points="226,170 206,206 216,206 196,238 200,239 222,210 210,210 229,171"/>
    </g>

    <g class="nox-figura">
        {{-- Cuerpo --}}
        <g class="nox-cuerpo">
            {{-- Cuello --}}
            <polygon class="nox-blanco" points="106,102 136,98 134,124 110,126"/>
            {{-- Brazo suelto (derecha) --}}
            <polygon class="nox-blanco nox-brazo-d" points="186,147 191,160 196,210 192,240 175,240 177,206 169,157"/>
            {{-- Torso: hombros anchos, cintura más angosta --}}
            <polygon class="nox-blanco" points="56,123 110,113 136,114 184,137 187,147 168,152 161,196 157,240 88,240 92,206 97,180 72,151"/>
            {{-- Brazo en jarra (izquierda) --}}
            <polygon class="nox-blanco nox-brazo-i" points="55,123 72,151 47,188 88,197 93,212 34,205 24,195"/>
            {{-- Facetas --}}
            <polygon class="nox-faceta" points="92,142 121,183 101,171"/>
            <polygon class="nox-faceta" points="164,139 184,141 180,173 166,169"/>
            <polygon class="nox-faceta" points="134,165 160,165 150,170"/>
            {{-- Huecos negros: clavícula y sombra del cuello --}}
            <polygon points="80,120 133,132 131,136 80,123" fill="#000"/>
            <polygon points="58,128 75,152 72,154 56,131" fill="#000"/>
            <polygon points="109,106 134,102 125,128" fill="#000"/>
        </g>

        {{-- Cabeza: pelo y cara en una sola forma --}}
        <g class="nox-cabeza">
            <polygon class="nox-blanco" points="104,3 103,37 168,3 145,49 195,39 161,63 175,78 151,79 161,95 143,87 134,103 115,108 104,105 94,105 92,92 80,90 87,82 52,62 82,63 67,54 88,52"/>
            <polygon class="nox-faceta" points="90,63 104,40 96,78"/>
            <polygon class="nox-faceta" points="113,70 124,88 118,89"/>

            {{-- Expresiones (solo una visible a la vez) --}}
            <g fill="#000">
                <g class="nox-cara" data-c="normal">
                    <g class="nox-ojos"><polygon points="95,83 116,92 113,96 103,92"/><polygon points="142,79 121,87 123,91 134,86"/></g>
                    <path class="nox-boca" d="M96 94 Q117 102 142 89 L133 100 Q117 109 104 101 Z"/>
                </g>
                {{-- Las demás se dibujaron en otra escala: se ajustan a la cara --}}
                <g transform="translate(118 93) scale(.82) translate(-121 -100)">
                    <g class="nox-cara" data-c="feliz">
                        <g class="nox-ojos"><polygon points="96,97 106,87 117,97 113,99 106,93 100,99"/><polygon points="125,97 136,87 146,97 142,99 136,93 129,99"/></g>
                        <path class="nox-boca" d="M95 101 L147 101 L138 117 L121 125 L104 117 Z"/>
                    </g>
                    <g class="nox-cara" data-c="curioso">
                        <g class="nox-ojos"><polygon points="97,85 115,92 111,102 99,96"/><polygon points="127,96 145,91 143,95 128,99"/></g>
                        <path class="nox-boca" d="M110 111 L131 105 L129 110 L112 115 Z"/>
                    </g>
                    <g class="nox-cara" data-c="pensativo">
                        <g class="nox-ojos"><polygon points="97,93 116,95 115,98 98,96"/><polygon points="145,93 126,95 127,98 144,96"/></g>
                        <path class="nox-boca" d="M106 111 L136 109 L136 113 L106 115 Z"/>
                    </g>
                    <g class="nox-cara" data-c="sorprendido">
                        <g class="nox-ojos"><polygon points="106,84 117,93 106,103 96,93"/><polygon points="136,84 146,93 136,103 126,93"/></g>
                        <path class="nox-boca" d="M114 107 L128 107 L131 118 L121 124 L111 118 Z"/>
                    </g>
                    <g class="nox-cara" data-c="travieso">
                        <g class="nox-ojos"><polygon points="96,92 117,94 114,98 99,97"/><polygon points="147,86 126,95 129,99 143,93"/></g>
                        <path class="nox-boca" d="M88 97 Q121 122 155 94 L142 113 Q121 128 101 113 Z"/>
                    </g>
                    <g class="nox-cara" data-c="enfadado">
                        <g class="nox-ojos"><polygon points="92,82 118,96 112,101 97,92"/><polygon points="150,82 124,96 130,101 145,92"/></g>
                        <polygon class="nox-boca" points="98,106 105,101 112,108 118,101 124,108 130,101 137,108 144,103 139,118 103,118"/>
                    </g>
                    <g class="nox-cara" data-c="energizado">
                        <g class="nox-ojos"><polygon points="93,85 118,95 113,101 98,94"/><polygon points="149,85 124,95 129,101 144,94"/></g>
                        <g class="nox-boca">
                            <path d="M95 101 L147 100 L140 116 L121 124 L102 116 Z"/>
                            <polyline points="100,104 107,111 114,104 121,111 128,104 135,111 142,104" fill="none" stroke="#fff" stroke-width="1.8"/>
                        </g>
                    </g>
                </g>
                <g class="nox-cara nox-cara-glitch" data-c="glitch">
                    <g class="nox-ojos">
                        <polygon points="95,83 116,92 113,96 103,92"/><polygon points="142,79 121,87 123,91 134,86"/>
                        <polygon class="nox-eco" points="99,82 120,91 117,95 107,91"/><polygon class="nox-eco" points="138,81 117,89 119,93 130,88"/>
                    </g>
                    <path class="nox-boca nox-corte-a" d="M96 94 Q117 102 142 89 L133 100 Q117 109 104 101 Z"/>
                    <rect class="nox-corte-b" x="94" y="96" width="50" height="2.5" fill="#fff"/>
                </g>
            </g>
        </g>
    </g>

    {{-- Rayo que cruza por delante del brazo --}}
    <g class="nox-rayos nox-rayos-frente">
        <polygon points="150,190 222,144 196,206 194,203 214,152 152,193"/>
    </g>
</svg>
