<?php

declare(strict_types=1);

return [
    'title' => 'Inicio',
    'welcome' => 'Te damos la bienvenida, :name',
    'welcome_plain' => 'Te damos la bienvenida',
    'today' => 'Hoy es :date.',
    'stats' => [
        'label' => 'De un vistazo',
        'pages' => 'Páginas',
        'unpublished' => 'Sin publicar',
    ],
    'actions' => [
        'label' => 'Tareas habituales',
        'new_page' => 'Nueva página',
        'site_texts' => 'Editar los textos del sitio',
    ],
    'see_all' => 'Ver las :count',
    'attention' => [
        'title' => 'Requiere atención',
        'clear' => 'Nada requiere atención.',
        'failed' => 'Falló',
        'draft' => 'Borrador, aún sin publicar',
        'late' => [
            'publish' => 'Ya debería haberse publicado',
            'unpublish' => 'Ya debería haberse despublicado',
            'publish_draft' => 'El borrador ya debería haberse publicado',
        ],
        'more' => [
            'overdue' => '{1} Ver el cambio con retraso|[2,*] Ver los :count cambios con retraso',
            'drafts' => '{1} Ver el borrador|[2,*] Ver los :count borradores',
        ],
    ],
    'upcoming' => [
        'title' => 'Próximamente',
        'publish' => 'Se publica',
        'unpublish' => 'Se despublica',
        'publish_draft' => 'Se publica el borrador',
        'in' => 'en :language',
    ],
    'recent' => [
        'title' => 'Cambios recientes',
        'empty' => 'Aún no hay cambios.',
        'empty_help' => 'Los cambios en las páginas aparecen aquí, primero los más recientes.',
    ],
];
