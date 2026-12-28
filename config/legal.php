<?php

/*
 * Datos de contacto que aparecen en /privacidad y /terminos.
 * Se ponen en el .env para no publicar un correo personal en el código.
 */
return [
    // Persona o empresa que responde por la app
    'responsable' => env('LEGAL_RESPONSABLE'),

    // Correo público para preguntas y reclamos sobre los datos
    'correo' => env('LEGAL_CORREO'),

    // Cámbiala cuando cambie el contenido de cualquiera de los dos textos
    'actualizado' => '28 de diciembre de 2026',
];
