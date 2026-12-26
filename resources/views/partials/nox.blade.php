{{-- Nox: la mascota de Midnight Rise. Solo la cabeza, toda blanca y quieta: habla y se expresa únicamente con los ojos.
     Las expresiones son grupos .nox-cara (data-c); se elige una con data-exp en el <svg> (lo maneja nox-core.js). --}}
<svg class="nox {{ $clase ?? '' }}" data-exp="normal" viewBox="44 -2 160 120" aria-hidden="true" focusable="false">
    <g class="nox-cabeza">
        <polygon class="nox-blanco" points="104,3 103,37 168,3 145,49 195,39 161,63 175,78 151,79 161,95 143,87 134,103 115,108 104,105 94,105 92,92 80,90 87,82 52,62 82,63 67,54 88,52"/>

        {{-- Expresiones: sin boca, todo con los ojos (siempre serios y afilados). Solo una visible a la vez. --}}
        <g fill="#000">
            <g class="nox-cara" data-c="normal">
                <g class="nox-ojos"><polygon points="95,81 116,90 113,94 103,90"/><polygon points="142,81 121,90 124,94 134,90"/></g>
            </g>
            {{-- Feliz: ojos que "sonríen" desde abajo, sin dejar de ser afilados --}}
            <g class="nox-cara" data-c="feliz">
                <g class="nox-ojos"><polygon points="95,88 106,83 116,88 113,91 106,87 98,91"/><polygon points="142,88 131,83 121,88 124,91 131,87 139,91"/></g>
            </g>
            {{-- Curioso: un ojo grande y el otro entrecerrado y alzado --}}
            <g class="nox-cara" data-c="curioso">
                <g class="nox-ojos"><polygon points="96,79 116,86 112,95 99,91"/><polygon points="122,84 142,78 141,81 123,87"/></g>
            </g>
            {{-- Pensativo: párpados a media altura, quietos --}}
            <g class="nox-cara" data-c="pensativo">
                <g class="nox-ojos"><polygon points="96,87 116,90 115,93 97,91"/><polygon points="141,87 121,90 122,93 140,91"/></g>
            </g>
            {{-- Sorprendido: se abren, casi sin inclinación --}}
            <g class="nox-cara" data-c="sorprendido">
                <g class="nox-ojos"><polygon points="97,81 115,84 113,95 99,93"/><polygon points="140,81 122,84 124,95 138,93"/></g>
            </g>
            {{-- Travieso: uno afilado y el otro tranquilo, mirada de "algo voy a hacer" --}}
            <g class="nox-cara" data-c="travieso">
                <g class="nox-ojos"><polygon points="96,86 116,89 114,92 99,90"/><polygon points="143,78 121,89 124,92 137,86"/></g>
            </g>
            {{-- Enfadado: V más cerrada y gruesa --}}
            <g class="nox-cara" data-c="enfadado">
                <g class="nox-ojos"><polygon points="92,75 118,90 112,96 99,88"/><polygon points="145,75 119,90 125,96 138,88"/></g>
            </g>
            {{-- Energizado: ojos en > < apretados --}}
            <g class="nox-cara" data-c="energizado">
                <g class="nox-ojos"><polygon points="96,79 116,86 97,93 99,89 109,86 98,83"/><polygon points="141,79 121,86 140,93 138,89 128,86 139,83"/></g>
            </g>
        </g>
    </g>
</svg>
