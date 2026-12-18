<?php

declare(strict_types=1);

return [
    'title' => 'Início',
    'welcome' => 'Olá, :name',
    'welcome_plain' => 'Olá',
    'today' => 'Hoje é :date.',
    'stats' => [
        'label' => 'Resumo',
        'pages' => 'Páginas',
        'unpublished' => 'Não publicadas',
    ],
    'actions' => [
        'label' => 'Tarefas comuns',
        'new_page' => 'Nova página',
        'site_texts' => 'Editar textos do site',
    ],
    'see_all' => 'Ver todas (:count)',
    'attention' => [
        'title' => 'Precisa de atenção',
        'clear' => 'Nada precisa de atenção.',
        'failed' => 'Falhou',
        'draft' => 'Rascunho, ainda não publicado',
        'late' => [
            'publish' => 'Já devia ter sido publicada',
            'unpublish' => 'Já devia ter sido despublicada',
            'publish_draft' => 'O rascunho já devia ter sido publicado',
        ],
        'more' => [
            'overdue' => '{1} Ver a alteração em atraso|[2,*] Ver as :count alterações em atraso',
            'drafts' => '{1} Ver o rascunho|[2,*] Ver os :count rascunhos',
        ],
    ],
    'upcoming' => [
        'title' => 'A seguir',
        'publish' => 'Publica',
        'unpublish' => 'Despublica',
        'publish_draft' => 'Publica o rascunho',
        'in' => 'em :language',
    ],
    'recent' => [
        'title' => 'Alterações recentes',
        'empty' => 'Ainda não há alterações.',
        'empty_help' => 'As alterações às páginas aparecem aqui, as mais recentes primeiro.',
    ],
];
