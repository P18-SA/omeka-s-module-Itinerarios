<?php
namespace Itinerarios;

return [
    'translator' => [
        'translation_file_patterns' => [
            [
                'type' => 'gettext',
                'base_dir' => dirname(__DIR__) . '/language',
                'pattern' => '%s.mo',
                'text_domain' => null,
            ],
        ],
    ],
    'view_manager' => [
        'template_path_stack' => [dirname(__DIR__) . '/view'],
        'strategies' => ['ViewJsonStrategy'],
    ],
    'block_layouts' => [
        'factories' => [
            'itinerario' => Service\Factories::class,
        ],
    ],
    'controllers' => [
        'factories' => [
            'Itinerarios\Controller\GeoJson' => Service\Factories::class,
            'Itinerarios\Controller\Admin\Preview' => Service\Factories::class,
        ],
    ],
    'router' => [
        'routes' => [
            // Descarga pública: /itinerarios/12/geojson?site=demo
            'itinerarios-geojson' => [
                'type' => 'Segment',
                'options' => [
                    'route' => '/itinerarios/:id/geojson',
                    'constraints' => ['id' => '\d+'],
                    'defaults' => [
                        'controller' => 'Itinerarios\Controller\GeoJson',
                        'action' => 'index',
                    ],
                ],
            ],
            'admin' => [
                'child_routes' => [
                    'itinerarios-vista-previa' => [
                        'type' => 'Literal',
                        'options' => [
                            'route' => '/itinerarios/vista-previa',
                            // La ruta padre fija __NAMESPACE__ = Omeka\Controller\Admin
                            'defaults' => [
                                '__NAMESPACE__' => 'Itinerarios\Controller\Admin',
                                'controller' => 'Preview',
                                'action' => 'index',
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
];
