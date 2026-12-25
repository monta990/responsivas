<?php

use Glpi\Event;

if (!defined('GLPI_ROOT')) {
   return;
}

/**
 * Responsivas — installation, update and uninstallation lifecycle.
 *
 * Database/configuration changes belong to the plugin lifecycle hook and use
 * GLPI's Migration API. Runtime HTTP code is intentionally kept out of here.
 */

/**
 * Versión del schema de configuración.
 * Incrementar cuando se agregue, renombre o elimine cualquier campo.
 * La función plugin_responsivas_migrateConfig() se encarga de aplicar
 * los cambios necesarios basándose en esta versión.
 */
define('PLUGIN_RESPONSIVAS_SCHEMA_VERSION', '1');

/**
 * Definición completa del schema de configuración del plugin.
 *
 * Cada campo incluye:
 *   - 'default'  : valor por defecto
 *   - 'type'     : 'string' | 'int' | 'number' | 'bool' | 'text'
 *   - 'since'    : versión del schema donde se introdujo el campo
 *   - 'group'    : agrupación lógica para migraciones selectivas
 *   - 'migrate'  : 'reset' = sobrescribir si schema bumped | 'keep' = nunca sobrescribir
 *
 * Para agregar un campo nuevo:
 *   1. Añadirlo aquí con 'since' => siguiente versión
 *   2. Incrementar PLUGIN_RESPONSIVAS_SCHEMA_VERSION
 *   3. Los campos con 'migrate'=>'reset' se restauran al default en la migración
 *   4. Los campos con 'migrate'=>'keep' solo se insertan si no existen (nunca se pisan)
 */
/**
 * @return array<string, array{default: mixed, type: string, since: string, group: string, migrate: string}>
 */
function plugin_responsivas_getSchemaFields(): array {
   // Neutral operational examples for new installations. Administrators should
   // adapt document wording and review any binding terms with their legal team.
   $pc_intro_default = "Este documento registra la asignación del activo de TI **{activo}** a **{nombre}**, con las características que se indican a continuación:";
   $pc_cuerpo_default = "La persona usuaria y el área responsable dejan constancia de la entrega y recepción del activo descrito. Las condiciones específicas de uso, custodia, reporte de incidentes y devolución deberán ajustarse a las políticas internas vigentes de la organización.\n1. Revisar el estado y los accesorios recibidos, y comunicar cualquier diferencia al momento de la entrega.\n2. Utilizar el activo de acuerdo con las funciones autorizadas y las políticas de uso aplicables.\n3. Proteger el equipo y la información que contiene, y reportar oportunamente cualquier falla, pérdida o incidente.\n4. Coordinar la devolución del activo y sus accesorios cuando sea requerida, dejando registro de su condición.\n\n{clausula_vida_util}";
   $pc_vida_util_factura_default = "Registro de compra: {fecha_compra}. Documento de referencia: {factura}, proveedor: {proveedor}. La vida útil se determinará conforme a la política interna aplicable.";
   $pc_vida_util_sin_default = "La vida útil estimada se determinará conforme a los registros del activo y a la política interna aplicable.";

   $pri_intro_default = "Este documento registra la asignación de la impresora **{activo}** a **{nombre}**, con las características que se indican a continuación:";
   $pri_cuerpo_default = "La persona usuaria y el área responsable dejan constancia de la entrega y recepción de la impresora descrita. Las condiciones específicas de uso y custodia deberán ajustarse a las políticas internas vigentes de la organización.\n1. Verificar el estado del equipo y los accesorios recibidos.\n2. Utilizar la impresora conforme a las funciones autorizadas y a las políticas de uso aplicables.\n3. Reportar oportunamente fallas, daños, pérdida o cualquier incidente relacionado con el equipo.\n4. Coordinar la devolución del equipo y sus accesorios cuando sea requerida.";
   $pho_apertura_default = "En {lugar}, a las {hora} horas del {fecha}, se documenta la entrega en préstamo del teléfono a **{nombre}** por parte del área responsable. Los datos del activo y las condiciones acordadas se registran para referencia de las partes.";
   $pho_clausulas_default = "1. **Identificación del equipo:** Marca: **{marca}**, modelo: **{modelo}**, condición: **{estado}**, almacenamiento: **{almacenamiento}**, RAM: **{ram}**, serie: **{serie_uuid}**, IMEI: **{imei}**, línea: **{linea}**, valor registrado: **{precio}**.\n2. La persona receptora confirma que tuvo oportunidad de revisar el equipo y dejar constancia de su condición y accesorios.\n3. El uso del equipo y de la línea se sujetará a las políticas internas y a las condiciones comunicadas por la organización.\n4. La persona receptora deberá reportar oportunamente fallas, pérdida, robo o incidentes que afecten el equipo o la información que contiene.\n5. La transferencia del equipo o de la línea a otra persona deberá coordinarse con el área responsable de acuerdo con las políticas internas.\n6. La fecha, el periodo de préstamo, los accesorios entregados y el procedimiento de devolución deberán quedar documentados por la organización.\n7. Cualquier condición sobre daños, pérdidas, reposición o responsabilidades deberá definirse expresamente en las políticas o acuerdos aplicables, revisados por la organización antes de utilizar este formato.\n8. La devolución se documentará registrando la fecha, la condición del equipo y los accesorios recibidos.\n\n{clausula_vida_util}";
   $pho_testigos_default = "Personas que presencian la entrega (cuando aplique): {testigo1} y {testigo2}. Sus firmas dejan constancia de que presenciaron el registro de entrega.";
   $pho_vida_util_factura_default = "Registro de compra: {fecha_compra}. Documento de referencia: {factura}, proveedor: {proveedor}. La vida útil se determinará conforme a la política interna aplicable.";
   $pho_vida_util_sin_default = "La vida útil estimada se determinará conforme a los registros del activo y a la política interna aplicable.";

   return [
      // ── General ──────────────────────────────────────── since v1, keep
      'timezone'             => ['default'=>date_default_timezone_get(), 'type'=>'string', 'since'=>'1',     'group'=>'general',   'migrate'=>'keep'],
      'check_updates'         => ['default'=>1,                           'type'=>'bool',   'since'=>'1.6.9', 'group'=>'general',   'migrate'=>'keep'],
      'show_employee_number' => ['default'=>1,                           'type'=>'bool',   'since'=>'1',     'group'=>'general',   'migrate'=>'keep'],
      'show_qr'              => ['default'=>1,                           'type'=>'bool',   'since'=>'1',     'group'=>'general',   'migrate'=>'keep'],
      'company_name'         => ['default'=>'',                  'type'=>'string', 'since'=>'1',     'group'=>'general',   'migrate'=>'keep'],
      'currency'             => ['default'=>'',                         'type'=>'string', 'since'=>'1',     'group'=>'general',   'migrate'=>'keep'],
      'pdf_compression'      => ['default'=>1,                           'type'=>'bool',   'since'=>'1.4.2', 'group'=>'general',   'migrate'=>'keep'],
      'pdf_protection'       => ['default'=>1,                           'type'=>'bool',   'since'=>'1.4.2', 'group'=>'general',   'migrate'=>'keep'],
      'watermark_text'       => ['default'=>'',                          'type'=>'string', 'since'=>'1.4.2', 'group'=>'general',   'migrate'=>'keep'],
      'watermark_opacity'    => ['default'=>25,                          'type'=>'int',    'since'=>'1.4.2', 'group'=>'general',   'migrate'=>'keep'],
      // ── Testigos / representante ──────────────────────── since v1, keep
      'testigo_1'            => ['default'=>0,                           'type'=>'int',    'since'=>'1', 'group'=>'witnesses', 'migrate'=>'keep'],
      'testigo_2'            => ['default'=>0,                           'type'=>'int',    'since'=>'1', 'group'=>'witnesses', 'migrate'=>'keep'],
      'representante'        => ['default'=>0,                           'type'=>'int',    'since'=>'1', 'group'=>'witnesses', 'migrate'=>'keep'],
      'cellphone_type_id'    => ['default'=>0,                          'type'=>'int',    'since'=>'1', 'group'=>'witnesses', 'migrate'=>'keep'],
      // ── Footer PC ────────────────────────────────────── since v1, keep
      'pc_footer_left_1'     => ['default'=>'Original: Organización',         'type'=>'string', 'since'=>'1',     'group'=>'footer_pc', 'migrate'=>'keep'],
      'pc_footer_right_1'    => ['default'=>'Copia: Persona usuaria',        'type'=>'string', 'since'=>'1',     'group'=>'footer_pc', 'migrate'=>'keep'],
      'pc_footer_left_2'     => ['default'=>'',              'type'=>'string', 'since'=>'1',     'group'=>'footer_pc', 'migrate'=>'keep'],
      'pc_footer_right_2'    => ['default'=>'',        'type'=>'string', 'since'=>'1',     'group'=>'footer_pc', 'migrate'=>'keep'],
      'pc_font_size'         => ['default'=>10,                          'type'=>'number',    'since'=>'1',     'group'=>'footer_pc', 'migrate'=>'keep'],
      'pc_show_comodato_sigs'=> ['default'=>0,                           'type'=>'bool',   'since'=>'1.4.2', 'group'=>'footer_pc', 'migrate'=>'keep'],
      // ── Footer Impresoras ─────────────────────────────── since v1, keep
      'pri_footer_left_1'    => ['default'=>'Original: Organización',         'type'=>'string', 'since'=>'1',     'group'=>'footer_pri','migrate'=>'keep'],
      'pri_footer_right_1'   => ['default'=>'Copia: Persona usuaria',        'type'=>'string', 'since'=>'1',     'group'=>'footer_pri','migrate'=>'keep'],
      'pri_footer_left_2'    => ['default'=>'',              'type'=>'string', 'since'=>'1',     'group'=>'footer_pri','migrate'=>'keep'],
      'pri_footer_right_2'   => ['default'=>'',        'type'=>'string', 'since'=>'1',     'group'=>'footer_pri','migrate'=>'keep'],
      'pri_font_size'        => ['default'=>10,                          'type'=>'number',    'since'=>'1',     'group'=>'footer_pri','migrate'=>'keep'],
      'pri_show_comodato_sigs'=> ['default'=>0,                          'type'=>'bool',   'since'=>'1.4.2', 'group'=>'footer_pri','migrate'=>'keep'],
      // ── Footer Teléfonos ──────────────────────────────── since v1, keep
      'pho_footer_left_1'    => ['default'=>'Original: Organización',         'type'=>'string', 'since'=>'1', 'group'=>'footer_pho','migrate'=>'keep'],
      'pho_footer_right_1'   => ['default'=>'Copia: Persona usuaria',        'type'=>'string', 'since'=>'1', 'group'=>'footer_pho','migrate'=>'keep'],
      'pho_footer_left_2'    => ['default'=>'',              'type'=>'string', 'since'=>'1', 'group'=>'footer_pho','migrate'=>'keep'],
      'pho_footer_right_2'   => ['default'=>'',        'type'=>'string', 'since'=>'1', 'group'=>'footer_pho','migrate'=>'keep'],
      'pho_font_size'        => ['default'=>9,                           'type'=>'number',    'since'=>'1', 'group'=>'footer_pho','migrate'=>'keep'],
      // ── Correo ────────────────────────────────────────── since v1, keep
      'email_subject'        => ['default'=>'Responsivas de activos asignados', 'type'=>'string', 'since'=>'1', 'group'=>'email', 'migrate'=>'keep'],
      'email_body'           => ['default'=>"Estimado colaborador,\n\nSe adjuntan sus responsivas y contratos de comodato de los activos asignados a su nombre.\n\nPor favor conserve este documento para cualquier aclaración futura.", 'type'=>'text', 'since'=>'1', 'group'=>'email', 'migrate'=>'keep'],
      'email_footer'         => ['default'=>'Este correo fue generado automáticamente por el sistema de responsivas. No responda a este mensaje.', 'type'=>'text', 'since'=>'1', 'group'=>'email', 'migrate'=>'keep'],
      // ── Plantillas de documento ───────────────────────── since v1, reset on schema bump
      'pc_titulo'            => ['default'=>'CONSTANCIA DE ASIGNACIÓN DE ACTIVO DE TI', 'type'=>'text', 'since'=>'1', 'group'=>'template', 'migrate'=>'reset'],
      'pc_intro'             => ['default'=>$pc_intro_default,   'type'=>'text', 'since'=>'1', 'group'=>'template', 'migrate'=>'reset'],
      'pc_cuerpo'            => ['default'=>$pc_cuerpo_default,  'type'=>'text', 'since'=>'1', 'group'=>'template', 'migrate'=>'reset'],
      'pc_vida_util_factura' => ['default'=>$pc_vida_util_factura_default, 'type'=>'text', 'since'=>'1.5.0', 'group'=>'template', 'migrate'=>'keep'],
      'pc_vida_util_sin'     => ['default'=>$pc_vida_util_sin_default,     'type'=>'text', 'since'=>'1.5.0', 'group'=>'template', 'migrate'=>'keep'],
      'pri_titulo'           => ['default'=>'CONSTANCIA DE ASIGNACIÓN DE IMPRESORA', 'type'=>'text', 'since'=>'1', 'group'=>'template', 'migrate'=>'reset'],
      'pri_intro'            => ['default'=>$pri_intro_default,  'type'=>'text', 'since'=>'1', 'group'=>'template', 'migrate'=>'reset'],
      'pri_cuerpo'           => ['default'=>$pri_cuerpo_default, 'type'=>'text', 'since'=>'1', 'group'=>'template', 'migrate'=>'reset'],
      'pho_titulo'           => ['default'=>'REGISTRO DE ENTREGA Y PRÉSTAMO DE TELÉFONO', 'type'=>'text', 'since'=>'1', 'group'=>'template', 'migrate'=>'reset'],
      'pho_apertura'         => ['default'=>$pho_apertura_default,  'type'=>'text', 'since'=>'1', 'group'=>'template', 'migrate'=>'reset'],
      'pho_clausulas'        => ['default'=>$pho_clausulas_default, 'type'=>'text', 'since'=>'1', 'group'=>'template', 'migrate'=>'reset'],
      'pho_testigos'         => ['default'=>$pho_testigos_default,  'type'=>'text', 'since'=>'1', 'group'=>'template', 'migrate'=>'reset'],
      'pho_vida_util_factura' => ['default'=>$pho_vida_util_factura_default, 'type'=>'text', 'since'=>'1.2.6', 'group'=>'template', 'migrate'=>'keep'],
      'pho_vida_util_sin'     => ['default'=>$pho_vida_util_sin_default,     'type'=>'text', 'since'=>'1.2.6', 'group'=>'template', 'migrate'=>'keep'],
      // ── Schema version ────────────────────────────────── internal, always reset
      'pc_enable_visual_inspection'  => ['default'=>1, 'type'=>'bool', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pc_enable_return_form'        => ['default'=>1, 'type'=>'bool', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pri_enable_visual_inspection' => ['default'=>1, 'type'=>'bool', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pri_enable_return_form'       => ['default'=>1, 'type'=>'bool', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pho_enable_visual_inspection' => ['default'=>1, 'type'=>'bool', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pho_enable_return_form'       => ['default'=>1, 'type'=>'bool', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pc_inspection_title'          => ['default'=>'FORMATO DE INSPECCIÓN VISUAL DE COMPUTADORA', 'type'=>'text', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pc_inspection_instructions'   => ['default'=>'Registre a mano la condición física del equipo, daños visibles, faltantes y observaciones relevantes al momento de la entrega.', 'type'=>'text', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pc_return_title'              => ['default'=>'FORMATO DE DEVOLUCIÓN DE COMPUTADORA', 'type'=>'text', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pc_return_instructions'       => ['default'=>'Registre a mano la condición física del equipo, daños visibles, faltantes y observaciones relevantes al momento de la devolución.', 'type'=>'text', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pri_inspection_title'         => ['default'=>'FORMATO DE INSPECCIÓN VISUAL DE IMPRESORA', 'type'=>'text', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pri_inspection_instructions'  => ['default'=>'Registre a mano la condición física del equipo, daños visibles, faltantes y observaciones relevantes al momento de la entrega.', 'type'=>'text', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pri_return_title'             => ['default'=>'FORMATO DE DEVOLUCIÓN DE IMPRESORA', 'type'=>'text', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pri_return_instructions'      => ['default'=>'Registre a mano la condición física del equipo, daños visibles, faltantes y observaciones relevantes al momento de la devolución.', 'type'=>'text', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pho_inspection_title'         => ['default'=>'FORMATO DE INSPECCIÓN VISUAL DE TELÉFONO', 'type'=>'text', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pho_inspection_instructions'  => ['default'=>'Registre a mano la condición física del equipo, daños visibles, faltantes y observaciones relevantes al momento de la entrega.', 'type'=>'text', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pho_return_title'             => ['default'=>'FORMATO DE DEVOLUCIÓN DE TELÉFONO', 'type'=>'text', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      'pho_return_instructions'      => ['default'=>'Registre a mano la condición física del equipo, daños visibles, faltantes y observaciones relevantes al momento de la devolución.', 'type'=>'text', 'since'=>'1.6.0', 'group'=>'manual_forms', 'migrate'=>'keep'],
      // ── Manual form footer settings: four editable properties per format
      'pc_inspection_footer_left_1'   => ['default'=>'Original: Organización',   'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pc_inspection_footer_right_1'  => ['default'=>'Copia: Persona usuaria',  'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pc_inspection_footer_left_2'   => ['default'=>'',        'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pc_inspection_footer_right_2'  => ['default'=>'',  'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pc_return_footer_left_1'       => ['default'=>'Original: Organización',   'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pc_return_footer_right_1'      => ['default'=>'Copia: Persona usuaria',  'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pc_return_footer_left_2'       => ['default'=>'',        'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pc_return_footer_right_2'      => ['default'=>'',  'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pri_inspection_footer_left_1'  => ['default'=>'Original: Organización',   'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pri_inspection_footer_right_1' => ['default'=>'Copia: Persona usuaria',  'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pri_inspection_footer_left_2'  => ['default'=>'',        'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pri_inspection_footer_right_2' => ['default'=>'',  'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pri_return_footer_left_1'      => ['default'=>'Original: Organización',   'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pri_return_footer_right_1'     => ['default'=>'Copia: Persona usuaria',  'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pri_return_footer_left_2'      => ['default'=>'',        'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pri_return_footer_right_2'     => ['default'=>'',  'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pho_inspection_footer_left_1'  => ['default'=>'Original: Organización',   'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pho_inspection_footer_right_1' => ['default'=>'Copia: Persona usuaria',  'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pho_inspection_footer_left_2'  => ['default'=>'',        'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pho_inspection_footer_right_2' => ['default'=>'',  'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pho_return_footer_left_1'      => ['default'=>'Original: Organización',   'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pho_return_footer_right_1'     => ['default'=>'Copia: Persona usuaria',  'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pho_return_footer_left_2'      => ['default'=>'',        'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'pho_return_footer_right_2'     => ['default'=>'',  'type'=>'string', 'since'=>'1.6.0', 'group'=>'manual_footer', 'migrate'=>'keep'],
      'config_schema_version'         => ['default'=>PLUGIN_RESPONSIVAS_SCHEMA_VERSION, 'type'=>'string', 'since'=>'1', 'group'=>'internal', 'migrate'=>'reset'],
   ];
}

/**
 * Valores por defecto del plugin.
 * Wrapper de compatibilidad — extrae los 'default' del schema.
 */
/** @return array<string, mixed> */
function plugin_responsivas_getDefaults(): array {
   return array_map(fn($f) => $f['default'], plugin_responsivas_getSchemaFields());
}

/**
 * Instalación
 */
/**
 * Limpia las cachés que pueden conservar Twig y los catálogos de idioma
 * después de una instalación o actualización del plugin.
 *
 * Se utiliza la API de caché nativa de GLPI cuando está disponible y,
 * adicionalmente, se elimina únicamente la caché compilada de Twig de
 * Responsivas. Esto evita borrar archivos de configuración, documentos o
 * logos del plugin.
 */
function plugin_responsivas_clearCaches(): void {
   // Cache nativa de GLPI: incluye las cachés de traducciones/I18n y Symfony.
   // GLPI 11 y 12 exponen resetAllCaches() como método de instancia.
   try {
      if (class_exists('\\Glpi\\Cache\\CacheManager')) {
         $cache_manager = new \Glpi\Cache\CacheManager();
         $cache_manager->resetAllCaches();
      }
   } catch (\Throwable $e) {
      Event::log(
         0,
         'plugin_responsivas',
         3,
         'plugin',
         'No se pudo limpiar la caché nativa de GLPI durante la instalación/actualización: ' . $e->getMessage()
      );
   }

   // Caché compilada específica de Twig de Responsivas.
   $twig_cache_dir = (defined('GLPI_CACHE_DIR') ? rtrim(GLPI_CACHE_DIR, '/\\') : sys_get_temp_dir())
      . '/responsivas_twig';

   if (!is_dir($twig_cache_dir)) {
      return;
   }

   try {
      $iterator = new \RecursiveIteratorIterator(
         new \RecursiveDirectoryIterator($twig_cache_dir, \FilesystemIterator::SKIP_DOTS),
         \RecursiveIteratorIterator::CHILD_FIRST
      );

      foreach ($iterator as $item) {
         if ($item->isDir()) {
            @rmdir($item->getPathname());
         } else {
            @unlink($item->getPathname());
         }
      }
   } catch (\Throwable $e) {
      Event::log(
         0,
         'plugin_responsivas',
         3,
         'plugin',
         'No se pudo limpiar la caché Twig de Responsivas: ' . $e->getMessage()
      );
   }
}


/**
 * Instalación
 */
function plugin_responsivas_install(): bool {

   $files_dir = (defined('GLPI_PLUGIN_DOC_DIR') ? rtrim(GLPI_PLUGIN_DOC_DIR, '/\\') . '/responsivas' : GLPI_ROOT . '/files/_plugins/responsivas');
   $logo_path = (defined('GLPI_PLUGIN_DOC_DIR') ? rtrim(GLPI_PLUGIN_DOC_DIR, '/\\') . '/responsivas/logo.png' : GLPI_ROOT . '/files/_plugins/responsivas/logo.png');

   // Logo base incluido en el plugin
   $default_logo = __DIR__ . '/logo.png';

   // Crear directorio files del plugin
   if (!is_dir($files_dir)) {
      if (!mkdir($files_dir, 0755, true)) {
         if (class_exists('Session')) {
            \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
               __('Could not create the Responsivas plugin files directory. Check permissions.', 'responsivas'),
               false,
               ERROR
            );
         }

         Event::log(
            0,
            'plugin_responsivas',
            3,
            'plugin',
            "No se pudo crear el directorio: $files_dir"
         );

         return false;
      }
   }

   // Resolve recovery before deciding whether the bundled default is needed.
   // The callback holds the shared lock through the actual copy operation.
   \GlpiPlugin\Responsivas\Paths::withLogoFile(static function (string $logoPath) use ($default_logo): void {
      if (!is_file($logoPath) && is_readable($default_logo)) {
         if (@copy($default_logo, $logoPath)) {
            @chmod($logoPath, 0644);
         }
      }
   });

   // Serialize schema migration with administrator configuration saves.
   \GlpiPlugin\Responsivas\Service\ConfigService::withConfigurationWriteLock(static function (): void {
      $existing = Config::getConfigurationValues('plugin_responsivas') ?? [];
      plugin_responsivas_migrateConfig($existing);
   });

   // Force GLPI/Twig/I18n caches to be rebuilt with the installed plugin files.
   plugin_responsivas_clearCaches();

   return true;
}


/**
 * Migración de configuración basada en schema versionado.
 *
 * Lógica:
 *  - Campos con migrate='reset': se restauran al default cuando config_schema_version
 *    es inferior a PLUGIN_RESPONSIVAS_SCHEMA_VERSION (o no existe).
 *  - Campos con migrate='keep': solo se insertan si no existen aún en BD.
 *
 * Para lanzar una migración en la próxima versión del plugin:
 *  1. Modifica el campo en getSchemaFields() (cambia default, type, etc.)
 *  2. Incrementa PLUGIN_RESPONSIVAS_SCHEMA_VERSION
 *  3. Esta función hará el resto automáticamente.
 */
/** @param array<string, mixed> $existing */
function plugin_responsivas_migrateConfig(array $existing): void {
   $schema   = plugin_responsivas_getSchemaFields();
   $defaults = plugin_responsivas_getDefaults();
   $stored_schema_version = $existing['config_schema_version'] ?? '0';

   $to_set = [];

   if (version_compare($stored_schema_version, PLUGIN_RESPONSIVAS_SCHEMA_VERSION, '<')) {
      // Schema bumped — resetear todos los campos marcados como 'reset'
      foreach ($schema as $key => $meta) {
         if ($meta['migrate'] === 'reset') {
            $to_set[$key] = $defaults[$key];
         }
      }
   }

   // Legacy values have ambiguous provenance: old database writers escaped
   // selected text fields, while old backup imports could store canonical text.
   // Never infer the encoding from the field contents alone. Preserve unresolved
   // values and let an administrator explicitly confirm conversion.
   $legacyEscapedKeys = \GlpiPlugin\Responsivas\Service\ConfigService::legacyHtmlEscapedTextKeys();
   $storageVersion = (int)($existing['config_text_storage_version'] ?? 0);
   $storedHashValue = $existing['config_text_storage_hashes'] ?? null;
   if (is_array($storedHashValue)) {
      $storedHashes = $storedHashValue;
   } elseif (is_string($storedHashValue)) {
      $decodedHashes = json_decode($storedHashValue, true);
      $storedHashes = is_array($decodedHashes) ? $decodedHashes : [];
   } else {
      $storedHashes = [];
   }

   $pendingValue = $existing['config_text_storage_pending_keys'] ?? [];
   if (is_string($pendingValue)) {
      $decodedPending = json_decode($pendingValue, true);
      $pendingKeys = is_array($decodedPending) ? $decodedPending : [];
   } elseif (is_array($pendingValue)) {
      $pendingKeys = $pendingValue;
   } else {
      $pendingKeys = [];
   }
   $pendingKeys = array_values(array_intersect(
      array_unique(array_filter($pendingKeys, 'is_string')),
      $legacyEscapedKeys
   ));
   $pendingKeys = array_values(array_diff($pendingKeys, array_keys($to_set)));

   foreach ($legacyEscapedKeys as $key) {
      if (!array_key_exists($key, $existing) || !is_string($existing[$key]) || array_key_exists($key, $to_set)) {
         continue;
      }
      // Older partial migrations already wrote valid hashes for known-canonical
      // fields while leaving the global marker at version 1. A matching per-field
      // fingerprint is sufficient proof regardless of that legacy global marker.
      $hasCanonicalFingerprint = isset($storedHashes[$key])
         && is_string($storedHashes[$key])
         && hash_equals($storedHashes[$key], hash('sha256', $existing[$key]));
      // A missing marker or changed fingerprint is not proof of escaping.
      // It is only enough to ask an administrator to review that field.
      if (!$hasCanonicalFingerprint
         && html_entity_decode($existing[$key], ENT_QUOTES | ENT_HTML5, 'UTF-8') !== $existing[$key]) {
         $pendingKeys[] = $key;
      }
   }
   $pendingKeys = array_values(array_filter(
      array_unique($pendingKeys),
      static fn(string $key): bool => is_string($existing[$key] ?? null)
         && html_entity_decode($existing[$key], ENT_QUOTES | ENT_HTML5, 'UTF-8') !== $existing[$key]
   ));

   // Insertar campos que no existen aún (migrate='keep' o nuevos desde 'since')
   foreach ($schema as $key => $meta) {
      if (!isset($existing[$key]) && !isset($to_set[$key])) {
         $to_set[$key] = $defaults[$key];
      }
   }

   // Fingerprint known-canonical values only. Pending fields remain without
   // a fingerprint until the administrator confirms their conversion.
   $mergedTextConfig = array_merge($existing, $to_set);
   $canonicalHashes = \GlpiPlugin\Responsivas\Service\ConfigService::hashLegacyTextValues($mergedTextConfig);
   foreach ($pendingKeys as $key) {
      unset($canonicalHashes[$key]);
   }
   // Version 2 enables per-field fingerprint checks; pending fields are tracked
   // separately and do not require downgrading the storage marker to version 1.
   $to_set['config_text_storage_version'] = (string)max(2, $storageVersion);
   $to_set['config_text_storage_pending_keys'] = json_encode($pendingKeys, JSON_THROW_ON_ERROR);
   $to_set['config_text_storage_hashes'] = json_encode($canonicalHashes, JSON_THROW_ON_ERROR);
   Config::setConfigurationValues('plugin_responsivas', $to_set);
}


/**
 * Actualización: aplica nuevos defaults sin sobrescribir valores existentes
 */
/**
 * @param mixed $current
 * @param mixed $new
 */
function plugin_responsivas_update(mixed $current, mixed $new): bool {
   // Serialize schema migration with administrator configuration saves.
   \GlpiPlugin\Responsivas\Service\ConfigService::withConfigurationWriteLock(static function (): void {
      $existing = Config::getConfigurationValues('plugin_responsivas') ?? [];
      plugin_responsivas_migrateConfig($existing);
   });

   // Always invalidate compiled templates and translation caches after update.
   plugin_responsivas_clearCaches();

   return true;
}



function plugin_responsivas_uninstall(): bool {
   global $DB;

   // Configuration is stored in GLPI's core configuration table.
   $DB->delete('glpi_configs', ['context' => 'plugin_responsivas']);

   Event::log(
      0,
      'plugin_responsivas',
      3,
      'plugin',
      __('Responsivas plugin uninstalled. Configuration deleted.', 'responsivas')
   );

   return true;
}
