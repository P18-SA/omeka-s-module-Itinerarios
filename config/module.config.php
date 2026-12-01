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
    'service_manager' => [
        'factories' => [
            'Itinerarios\Ruteo' => Service\Factories::class,
            'Itinerarios\Route' => Service\Factories::class,
            'Itinerarios\Lugares' => Service\Factories::class,
        ],
    ],
    'block_layouts' => [
        'factories' => [
            'itinerario' => Service\Factories::class,
            'itinerariosLista' => Service\Factories::class,
            'planificador' => Service\Factories::class,
            'mapaCapas' => Service\Factories::class,
        ],
    ],
    'controllers' => [
        'factories' => [
            'Itinerarios\Controller\GeoJson' => Service\Factories::class,
            'Itinerarios\Controller\Admin\Preview' => Service\Factories::class,
            'Itinerarios\Controller\Planificador' => Service\Factories::class,
        ],
    ],
    'form_elements' => [
        'invokables' => [
            Form\ConfigForm::class => Form\ConfigForm::class,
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
            // Planificador «Armá tu viaje»: lugares posibles y armado del plan
            'itinerarios-planificador' => [
                'type' => 'Segment',
                'options' => [
                    'route' => '/itinerarios/planificador/:action',
                    'constraints' => ['action' => 'lugares|plan'],
                    'defaults' => [
                        'controller' => 'Itinerarios\Controller\Planificador',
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
