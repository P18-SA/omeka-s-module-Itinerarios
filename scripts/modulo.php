<?php
/**
 * Instala, desinstala o muestra el estado de un módulo desde la línea de comandos,
 * con el mismo código que usa el panel (Omeka\ModuleManager). Para pruebas en el
 * contenedor de desarrollo:
 *
 *   docker compose exec omeka php modules/Itinerarios/scripts/modulo.php estado Itinerarios
 *   docker compose exec omeka php modules/Itinerarios/scripts/modulo.php instalar Itinerarios
 *   docker compose exec omeka php modules/Itinerarios/scripts/modulo.php desinstalar Itinerarios
 *
 * Actúa como el primer usuario con rol global_admin.
 */
[, $accion, $moduloId] = $argv + [null, null, null];
if (!in_array($accion, ['estado', 'instalar', 'desinstalar', 'activar', 'desactivar', 'actualizar'], true) || !$moduloId) {
    fwrite(STDERR, "Uso: php modulo.php estado|instalar|desinstalar|activar|desactivar|actualizar <Modulo>\n");
    exit(2);
}

chdir(dirname(__DIR__, 3));
require 'bootstrap.php';
$application = Omeka\Mvc\Application::init(require 'application/config/application.config.php');
$services = $application->getServiceManager();

$admin = $services->get('Omeka\EntityManager')->getRepository('Omeka\Entity\User')
    ->findOneBy(['role' => 'global_admin'], ['id' => 'ASC']);
$services->get('Omeka\AuthenticationService')->getStorage()->write($admin);

$manager = $services->get('Omeka\ModuleManager');
$modulo = $manager->getModule($moduloId);
if (!$modulo) {
    fwrite(STDERR, "No existe el módulo $moduloId\n");
    exit(1);
}
try {
    switch ($accion) {
        case 'instalar': $manager->install($modulo); break;
        case 'desinstalar': $manager->uninstall($modulo); break;
        case 'activar': $manager->activate($modulo); break;
        case 'desactivar': $manager->deactivate($modulo); break;
        case 'actualizar': $manager->upgrade($modulo); break;
    }
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
}
echo "$moduloId: " . $manager->getModule($moduloId)->getState() . "\n";
