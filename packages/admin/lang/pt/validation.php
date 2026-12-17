<?php

declare(strict_types=1);

return [
    'logo' => [
        'data_url' => 'Envie o logótipo como um URL de dados: data:image/png;base64,...',
        'size' => 'O logótipo pode ter no máximo 1 MB.',
        'type' => 'O logótipo tem de ser uma imagem PNG, JPEG, WebP ou SVG.',
    ],
    'icon' => 'Escolha um ícone da lista.',
    'sidebar' => [
        'unknown' => 'A barra lateral não tem a ligação [:link]. Ligações: :links.',
        'repeated' => '[:link] está duas vezes na barra lateral.',
        'repeated_section' => 'A secção [:section] está duas vezes na barra lateral.',
        'section_name' => 'Dê um nome à secção [:section].',
        'own_link' => 'A ligação ao ecrã Barra lateral não pode ser ocultada.',
    ],
    'locale' => [
        'signed_in' => 'Só um utilizador com sessão iniciada tem um idioma da administração.',
        'not_offered' => 'A administração não oferece o idioma [:locale].',
    ],
    'account' => '[:email] já tem uma conta.',
];
