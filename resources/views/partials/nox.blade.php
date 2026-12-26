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

            {{-- Expresiones: sin boca, todo con los ojos (siempre serios y afilados). Solo una visible a la vez. --}}
            <g fill="#000">
                <g class="nox-cara" data-c="normal">
                    <g class="nox-ojos"><polygon points="95,83 116,92 113,96 103,92"/><polygon points="142,79 121,87 123,91 134,86"/></g>
                </g>
                {{-- Feliz: ojos que "sonríen" desde abajo, sin dejar de ser afilados --}}
                <g class="nox-cara" data-c="feliz">
                    <g class="nox-ojos"><polygon points="95,90 106,85 116,90 113,93 106,89 98,93"/><polygon points="120,86 131,81 141,86 138,89 131,85 123,89"/></g>
                </g>
                {{-- Curioso: un ojo grande y el otro entrecerrado y alzado --}}
                <g class="nox-cara" data-c="curioso">
                    <g class="nox-ojos"><polygon points="96,81 116,88 112,97 99,93"/><polygon points="122,82 142,76 141,79 123,85"/></g>
                </g>
                {{-- Pensativo: párpados a media altura, quietos --}}
                <g class="nox-cara" data-c="pensativo">
                    <g class="nox-ojos"><polygon points="96,89 116,92 115,95 97,93"/><polygon points="141,85 121,88 122,91 140,89"/></g>
                </g>
                {{-- Sorprendido: se abren, casi sin inclinación --}}
                <g class="nox-cara" data-c="sorprendido">
                    <g class="nox-ojos"><polygon points="97,83 115,86 113,97 99,95"/><polygon points="140,79 122,82 123,93 138,91"/></g>
                </g>
                {{-- Travieso: uno afilado y el otro tranquilo, mirada de "algo voy a hacer" --}}
                <g class="nox-cara" data-c="travieso">
                    <g class="nox-ojos"><polygon points="96,88 116,91 114,94 99,92"/><polygon points="143,76 121,87 124,90 137,84"/></g>
                </g>
                {{-- Enfadado: V más cerrada y gruesa --}}
                <g class="nox-cara" data-c="enfadado">
                    <g class="nox-ojos"><polygon points="92,77 118,92 112,98 99,90"/><polygon points="146,73 120,88 126,94 138,85"/></g>
                </g>
                {{-- Energizado: ojos en > < apretados --}}
                <g class="nox-cara" data-c="energizado">
                    <g class="nox-ojos"><polygon points="96,81 116,88 97,95 99,91 109,88 98,85"/><polygon points="141,77 122,85 140,91 138,87 129,85 139,81"/></g>
                </g>
                {{-- Glitch: ojos con ecos y una franja que los corta --}}
                <g class="nox-cara nox-cara-glitch" data-c="glitch">
                    <g class="nox-ojos">
                        <polygon points="95,83 116,92 113,96 103,92"/><polygon points="142,79 121,87 123,91 134,86"/>
                        <polygon class="nox-eco" points="99,82 120,91 117,95 107,91"/><polygon class="nox-eco" points="138,81 117,89 119,93 130,88"/>
                    </g>
                    <rect class="nox-corte-b" x="93" y="88" width="52" height="2" fill="#fff"/>
                </g>
            </g>
        </g>
    </g>

    {{-- Rayo que cruza por delante del brazo --}}
    <g class="nox-rayos nox-rayos-frente">
        <polygon points="150,190 222,144 196,206 194,203 214,152 152,193"/>
    </g>
</svg>
