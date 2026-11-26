<?php
/*
 * Itinerarios para Omeka S
 * Copyright (C) 2026 Súbito Red Desarrollos S.R.L.
 *
 * This program is free software: you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the Free
 * Software Foundation, either version 3 of the License, or (at your option)
 * any later version. See the LICENSE file.
 */
namespace Itinerarios;

use Laminas\EventManager\Event;
use Laminas\EventManager\SharedEventManagerInterface;
use Laminas\Mvc\Controller\AbstractController;
use Laminas\Mvc\MvcEvent;
use Laminas\View\Renderer\PhpRenderer;
use Omeka\Permissions\Acl;
use Laminas\ServiceManager\ServiceLocatorInterface;
use Omeka\Module\AbstractModule;
use Omeka\Module\Exception\ModuleCannotInstallException;
use Omeka\Module\Manager as ModuleManager;

/**
 * Un itinerario es un ítem de Omeka con la clase itinerario:Itinerary. Sus paradas
 * son valores ordenados de itinerario:stop que enlazan a otros ítems; la nota de
 * cada parada es una anotación del valor. Ver la decisión en el README (ADR 1).
 */
class Module extends AbstractModule
{
    const NAMESPACE_URI = 'https://github.com/P18-SA/omeka-s-module-Itinerarios/blob/main/data/vocabularies/itinerario.ttl#';
    const PREFIX = 'itinerario';
    const CLASS_TERM = 'itinerario:Itinerary';
    const API_PREFIX = 'o-module-itinerarios';
    const SETTING_TEMPLATE = 'itinerarios_resource_template_id';

    public function getConfig()
    {
        return include __DIR__ . '/config/module.config.php';
    }

    public function onBootstrap(MvcEvent $event)
    {
        parent::onBootstrap($event);
        $acl = $this->getServiceLocator()->get('Omeka\Acl');
        // La descarga GeoJSON es pública; el controlador solo sirve itinerarios públicos
        $acl->allow(null, 'Itinerarios\Controller\GeoJson');
        // El planificador es para visitantes; la API filtra lo que cada uno puede ver
        $acl->allow(null, 'Itinerarios\Controller\Planificador');
        // La vista previa la usa quien puede editar ítems; la API aplica sus permisos a cada ítem
        $acl->allow(
            [Acl::ROLE_AUTHOR, Acl::ROLE_EDITOR, Acl::ROLE_REVIEWER, Acl::ROLE_SITE_ADMIN, Acl::ROLE_GLOBAL_ADMIN],
            'Itinerarios\Controller\Admin\Preview'
        );
    }

    public function install(ServiceLocatorInterface $services)
    {
        $translator = $this->installTranslator($services);
        if (!$this->isModuleActive($services, 'Mapping')) {
            throw new ModuleCannotInstallException($translator->translate(
                'The Itinerarios module requires the Mapping module. Install and activate Mapping first.' // @translate
            ));
        }

        $api = $services->get('Omeka\ApiManager');
        $existing = $api->search('vocabularies', ['prefix' => self::PREFIX])->getContent();
        if ($existing && $existing[0]->namespaceUri() !== self::NAMESPACE_URI) {
            throw new ModuleCannotInstallException(sprintf(
                $translator->translate('The vocabulary prefix "%s" is already used by another vocabulary.'), // @translate
                self::PREFIX
            ));
        }
        if (!$existing) {
            $services->get('Omeka\RdfImporter')->import('file', [
                'o:namespace_uri' => self::NAMESPACE_URI,
                'o:prefix' => self::PREFIX,
                'o:label' => 'Itinerarios',
                'o:comment' => 'Routes made of ordered stops (Itinerarios module).',
            ], [
                'file' => __DIR__ . '/data/vocabularies/itinerario.ttl',
                'format' => 'turtle',
                'lang' => 'en',
            ]);
        }

        $template = $this->createResourceTemplate($services);
        $services->get('Omeka\Settings')->set(self::SETTING_TEMPLATE, $template->id());
        require_once __DIR__ . '/src/Ruteo.php'; // al instalar, Omeka todavía no carga src/
        Ruteo::crearTabla($services->get('Omeka\Connection'));
    }

    public function upgrade($oldVersion, $newVersion, ServiceLocatorInterface $services)
    {
        require_once __DIR__ . '/src/Ruteo.php'; // al actualizar, Omeka todavía no carga src/
        if (version_compare($oldVersion, '0.3.0', '<')) {
            // Recorridos por calles (OSRM): cache de respuestas
            Ruteo::crearTabla($services->get('Omeka\Connection'));
        }
    }

    public function getConfigForm(PhpRenderer $renderer)
    {
        $settings = $this->getServiceLocator()->get('Omeka\Settings');
        $form = $this->getServiceLocator()->get('FormElementManager')->get(Form\ConfigForm::class);
        $form->setData([
            'osrm_pie' => $settings->get(sprintf(Ruteo::SETTING_URL, 'pie'), Ruteo::URL_POR_DEFECTO['pie']),
            'osrm_auto' => $settings->get(sprintf(Ruteo::SETTING_URL, 'auto'), Ruteo::URL_POR_DEFECTO['auto']),
        ]);
        return $renderer->formCollection($form, false);
    }

    public function handleConfigForm(AbstractController $controller)
    {
        $form = $this->getServiceLocator()->get('FormElementManager')->get(Form\ConfigForm::class);
        $form->setData($controller->params()->fromPost());
        if (!$form->isValid()) {
            $controller->messenger()->addErrors($form->getMessages());
            return false;
        }
        $settings = $this->getServiceLocator()->get('Omeka\Settings');
        foreach (['pie', 'auto'] as $perfil) {
            $settings->set(sprintf(Ruteo::SETTING_URL, $perfil), trim($form->getData()['osrm_' . $perfil]));
        }
        return true;
    }

    /**
     * Borra la plantilla y el vocabulario. Los ítems quedan, pero pierden la clase
     * Itinerario y sus paradas: el README lo advierte antes de desinstalar.
     */
    public function uninstall(ServiceLocatorInterface $services)
    {
        $api = $services->get('Omeka\ApiManager');
        $settings = $services->get('Omeka\Settings');

        $templateId = $settings->get(self::SETTING_TEMPLATE);
        if ($templateId) {
            try {
                $api->delete('resource_templates', $templateId);
            } catch (\Omeka\Api\Exception\NotFoundException $e) {
                // Ya la borraron a mano.
            }
        }
        $settings->delete(self::SETTING_TEMPLATE);
        require_once __DIR__ . '/src/Ruteo.php';
        foreach (array_keys(Ruteo::URL_POR_DEFECTO) as $perfil) {
            $settings->delete(sprintf(Ruteo::SETTING_URL, $perfil));
        }
        Ruteo::borrarTabla($services->get('Omeka\Connection'));

        $vocabularies = $api->search('vocabularies', ['namespace_uri' => self::NAMESPACE_URI])->getContent();
        foreach ($vocabularies as $vocabulary) {
            $api->delete('vocabularies', $vocabulary->id());
        }
    }

    public function attachListeners(SharedEventManagerInterface $sharedEventManager)
    {
        $sharedEventManager->attach('*', 'api.context', [$this, 'filterApiContext']);
        $sharedEventManager->attach(
            'Omeka\Api\Representation\ItemRepresentation',
            'rep.resource.json',
            [$this, 'filterItemJsonLd']
        );
        // Editor del panel: vista previa del recorrido y filtro de paradas con ubicación
        foreach (['view.add.after', 'view.edit.after'] as $evento) {
            $sharedEventManager->attach('Omeka\Controller\Admin\Item', $evento, function (Event $event) {
                echo $event->getTarget()->partial('itinerarios/admin/editor');
            });
        }
        $sharedEventManager->attach('Omeka\Controller\Admin\Item', 'view.show.after', [$this, 'showRoute']);
        // Ficha pública de un itinerario: mapa del recorrido por calles y paradas
        $sharedEventManager->attach('Omeka\Controller\Site\Item', 'view.show.after', [$this, 'showSiteRoute']);
    }

    /**
     * Mapa del recorrido en la ficha de un itinerario del sitio público.
     */
    public function showSiteRoute(Event $event)
    {
        $view = $event->getTarget();
        $item = $view->item;
        $class = $item ? $item->resourceClass() : null;
        if (!$class || $class->term() !== self::CLASS_TERM) {
            return;
        }
        $siteSlug = $view->site->slug();
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet/dist/leaflet.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('css/itinerarios.css', 'Itinerarios'));
        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet/dist/leaflet.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/itinerario-mapa.js', 'Itinerarios'), 'text/javascript', ['defer' => 'defer']);
        echo $view->partial('common/block-layout/itinerario', [
            'itinerary' => $item,
            'route' => $this->getServiceLocator()->get('Itinerarios\Route')->forItinerary($item, $siteSlug),
            'height' => 480,
            'showList' => true,
            'showHeading' => false,
            'geojsonUrl' => $item->isPublic()
                ? $view->url('itinerarios-geojson', ['id' => $item->id()], ['query' => ['site' => $siteSlug]]) : null,
        ]);
    }

    /**
     * Mapa del recorrido en la ficha de un itinerario del panel.
     */
    public function showRoute(Event $event)
    {
        $view = $event->getTarget();
        $item = $view->item;
        $class = $item ? $item->resourceClass() : null;
        if (!$class || $class->term() !== self::CLASS_TERM) {
            return;
        }
        echo $view->partial('itinerarios/admin/show', [
            'route' => $this->getServiceLocator()->get('Itinerarios\Route')->forItinerary($item),
            'geojsonUrl' => $item->isPublic() ? $view->url('itinerarios-geojson', ['id' => $item->id()]) : null,
        ]);
    }

    public function filterApiContext(Event $event)
    {
        $context = $event->getParam('context');
        $context[self::API_PREFIX] = 'https://github.com/P18-SA/omeka-s-module-Itinerarios#';
        $event->setParam('context', $context);
    }

    /**
     * Agrega al JSON-LD de cada itinerario el recorrido calculado: paradas en orden
     * con sus coordenadas de Mapping, nota y distancia desde la parada anterior.
     */
    public function filterItemJsonLd(Event $event)
    {
        $item = $event->getTarget();
        $class = $item->resourceClass();
        if (!$item->id() || !$class || $class->term() !== self::CLASS_TERM) {
            return;
        }
        $services = $this->getServiceLocator();
        $route = $services->get('Itinerarios\Route');
        $jsonLd = $event->getParam('jsonLd');
        $jsonLd[self::API_PREFIX . ':route'] = $route->forItinerary($item);
        if ($item->isPublic()) {
            $url = $services->get('ViewHelperManager')->get('url');
            $jsonLd[self::API_PREFIX . ':geojson'] = $url('itinerarios-geojson', ['id' => $item->id()], ['force_canonical' => true]);
        }
        $event->setParam('jsonLd', $jsonLd);
    }

    /**
     * Mientras se instala, Omeka todavía no cargó la configuración del módulo, así
     * que sus traducciones no están en el traductor. Se leen del .mo del idioma
     * actual y, si un texto no está, se usa el traductor de Omeka.
     */
    private function installTranslator(ServiceLocatorInterface $services)
    {
        $translator = $services->get('MvcTranslator');
        $inner = method_exists($translator, 'getTranslator') ? $translator->getTranslator() : null;
        $locale = ($inner && method_exists($inner, 'getLocale')) ? $inner->getLocale() : null;
        $locale = $locale ?: ($services->get('Omeka\Settings')->get('locale') ?: 'en_US');

        $messages = [];
        foreach ([$locale, strtok($locale, '_-')] as $candidate) {
            $file = __DIR__ . "/language/$candidate.mo";
            if (is_readable($file)) {
                $messages = (new \Laminas\I18n\Translator\Loader\Gettext())->load($candidate, $file)->getArrayCopy();
                break;
            }
        }
        return new class($translator, $messages) {
            private $translator;
            private $messages;

            public function __construct($translator, array $messages)
            {
                $this->translator = $translator;
                $this->messages = $messages;
            }

            public function translate($message)
            {
                return $this->messages[$message] ?? $this->translator->translate($message);
            }
        };
    }

    private function isModuleActive(ServiceLocatorInterface $services, $moduleId)
    {
        $module = $services->get('Omeka\ModuleManager')->getModule($moduleId);
        return $module && $module->getState() === ModuleManager::STATE_ACTIVE;
    }

    /**
     * Plantilla «Itinerario». Las etiquetas se traducen al idioma configurado en
     * Omeka en el momento de instalar. Con NumericDataTypes activo, distancia y
     * duración aceptan además sus tipos numéricos.
     */
    private function createResourceTemplate(ServiceLocatorInterface $services)
    {
        $api = $services->get('Omeka\ApiManager');
        $t = $this->installTranslator($services);
        $numeric = $this->isModuleActive($services, 'NumericDataTypes');

        $propertyId = function ($term) use ($api) {
            return $api->search('properties', ['term' => $term])->getContent()[0]->id();
        };
        $field = function ($term, $label, $comment, array $dataTypes, $required = false) use ($propertyId) {
            return [
                'o:property' => ['o:id' => $propertyId($term)],
                'o:alternate_label' => $label,
                'o:alternate_comment' => $comment,
                'o:data_type' => $dataTypes,
                'o:is_required' => $required,
                'o:is_private' => false,
            ];
        };

        $properties = [
            $field('dcterms:title', $t->translate('Title'), $t->translate('Name of the itinerary.'), ['literal'], true), // @translate
            $field('dcterms:description', $t->translate('Description'), $t->translate('What the route is about and who it is for.'), ['literal']), // @translate
            $field(
                'itinerario:stop',
                $t->translate('Stops'), // @translate
                $t->translate('Items visited by the route, in order. Drag the values to reorder them. Use the annotation button of each stop to add a note.'), // @translate
                ['resource:item']
            ),
            $field(
                'itinerario:estimatedDistance',
                $t->translate('Estimated distance (meters)'), // @translate
                $t->translate('Length of the route as walked or driven. If empty, the straight-line distance between stops is shown.'), // @translate
                $numeric ? ['numeric:integer', 'literal'] : ['literal']
            ),
            $field(
                'itinerario:estimatedDuration',
                $t->translate('Estimated duration'), // @translate
                $t->translate('Time needed to complete the route.'), // @translate
                $numeric ? ['numeric:duration', 'literal'] : ['literal']
            ),
            $field('itinerario:travelMode', $t->translate('Travel mode'), $t->translate('On foot, by bicycle, by car…'), ['literal']), // @translate
        ];

        $classId = $api->search('resource_classes', ['term' => self::CLASS_TERM])->getContent()[0]->id();
        return $api->create('resource_templates', [
            'o:label' => $t->translate('Itinerary'), // @translate
            'o:resource_class' => ['o:id' => $classId],
            'o:title_property' => ['o:id' => $propertyId('dcterms:title')],
            'o:description_property' => ['o:id' => $propertyId('dcterms:description')],
            'o:resource_template_property' => $properties,
        ])->getContent();
    }
}
