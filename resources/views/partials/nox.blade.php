{{-- Nox: la mascota de Midnight Rise. Solo la cabeza, toda blanca y quieta: habla y se expresa únicamente con los ojos.
     Las expresiones son grupos .nox-cara (data-c); se elige una con data-exp en el <svg> (lo maneja nox-core.js). --}}
<svg class="nox {{ $clase ?? '' }}" data-exp="normal" viewBox="44 -2 160 120" aria-hidden="true" focusable="false">
    <g class="nox-cabeza">
        <polygon class="nox-blanco" points="104,3 103,37 168,3 145,49 195,39 161,63 175,78 151,79 161,95 143,87 134,103 115,108 104,105 94,105 92,92 80,90 87,82 52,62 82,63 67,54 88,52"/>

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
        </g>
    </g>
</svg>
