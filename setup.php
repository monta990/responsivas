<?php

use Glpi\Plugin\Hooks;
use GlpiPlugin\Responsivas\UserTab;

if (!defined('GLPI_ROOT')) {
   return;
}

/**
 * Responsivas — setup.php
 *
 * Bootstrap intentionally remains small. Runtime classes are PSR-4 loaded
 * from src/ by GLPI's plugin autoloader; HTTP entry points are Symfony
 * Controllers under src/Controller/.
 */
define('PLUGIN_RESPONSIVAS_VERSION', '1.6.12');
define('PLUGIN_RESPONSIVAS_MIN_GLPI', '11.0');
// GLPI 13 is temporarily enabled for isolated validation only; plugin.xml still lists 11/12.
define('PLUGIN_RESPONSIVAS_MAX_GLPI', '13.99');

/**
 * Inicialización del plugin.
 */
function plugin_init_responsivas(): void
{
   global $PLUGIN_HOOKS;

   // GLPI 11 exposes this legacy hook; GLPI 12 removed it.
   if (version_compare(GLPI_VERSION, '12.0.0', '<')) {
      $PLUGIN_HOOKS['csrf_compliant']['responsivas'] = true;
   }

   // The User tab is loaded as an AJAX fragment. Register its behavior on the
   // parent User form page so GLPI applies the document's CSP nonce to this file.
   if (str_contains($_SERVER['REQUEST_URI'] ?? '', 'user.form.php')) {
      $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['responsivas'][] = 'js/user-tab.js';
   }

   // The configuration URL is resolved through the plugin Controller route.
   $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['responsivas'] = 'config';

   // Registration of the User tab uses the PSR-4 class directly.
   Plugin::registerClass(UserTab::class, ['addtabon' => ['User']]);
}

/**
 * Información del plugin
 */
/** @return array<string, mixed> */
function plugin_version_responsivas(): array {
   return [
      'name'          => 'Responsivas',
      'version'       => PLUGIN_RESPONSIVAS_VERSION,
      'author'        => 'Edwin Elias Alvarez',
      'license'       => 'GPLv3+',
      'csp_compliant' => true,
      'homepage'      => 'https://github.com/monta990/responsivas',
      'minphpversion' => '8.2',
      'requirements'  => [
         'glpi' => [
            'min' => PLUGIN_RESPONSIVAS_MIN_GLPI,
            'max' => PLUGIN_RESPONSIVAS_MAX_GLPI,
         ],
      ],
   ];
}

/**
 * Verifica prerrequisitos antes de activar el plugin.
 * GLPI llama esta función automáticamente.
 */
function plugin_responsivas_check_prerequisites(): bool
{
   // PHP minimum 8.2
   if (version_compare(PHP_VERSION, '8.2', '<')) {
      $message = sprintf(
         __('Responsivas requires PHP 8.2 or higher. Current version: %s', 'responsivas'),
         PHP_VERSION
      );
      echo '<div class="alert alert-danger">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</div>';
      return false;
   }

   // Required PHP extensions for image processing, localized dates and JSON.
   foreach (['fileinfo', 'gd', 'intl', 'json'] as $extension) {
      if (!extension_loaded($extension)) {
         $message = sprintf(
            __('Responsivas requires the PHP extension %s.', 'responsivas'),
            $extension
         );
         echo '<div class="alert alert-danger">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</div>';
         return false;
      }
   }

   // TCPDF debe estar disponible (lo incluye GLPI en vendor)
   if (!class_exists('TCPDF') && !file_exists(GLPI_ROOT . '/vendor/tecnickcom/tcpdf/tcpdf.php')) {
      $message = __('Responsivas requires TCPDF, which must be available in the GLPI vendor directory.', 'responsivas');
      echo '<div class="alert alert-danger">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</div>';
      return false;
   }

   return true;
}

