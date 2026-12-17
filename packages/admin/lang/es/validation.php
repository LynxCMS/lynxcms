<?php

declare(strict_types=1);

return [
    'logo' => [
        'data_url' => 'Envía el logotipo como una URL de datos: data:image/png;base64,...',
        'size' => 'El logotipo puede tener como máximo 1 MB.',
        'type' => 'El logotipo debe ser una imagen PNG, JPEG, WebP o SVG.',
    ],
    'icon' => 'Elige un icono de la lista.',
    'sidebar' => [
        'unknown' => 'La barra lateral no tiene el enlace [:link]. Enlaces: :links.',
        'repeated' => '[:link] está dos veces en la barra lateral.',
        'repeated_section' => 'La sección [:section] está dos veces en la barra lateral.',
        'section_name' => 'Dé un nombre a la sección [:section].',
        'own_link' => 'El enlace a la pantalla Barra lateral no se puede ocultar.',
    ],
    'locale' => [
        'signed_in' => 'Solo un usuario con la sesión iniciada tiene un idioma del panel.',
        'not_offered' => 'El panel no ofrece el idioma [:locale].',
    ],
    'account' => '[:email] ya tiene una cuenta.',
];
