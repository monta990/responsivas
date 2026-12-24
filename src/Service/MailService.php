<?php
declare(strict_types=1);

namespace GlpiPlugin\Responsivas\Service;

use GlpiPlugin\Responsivas\Exception\MissingEntityLocationException;
use GlpiPlugin\Responsivas\Generator;
use GlpiPlugin\Responsivas\Paths;
use GlpiPlugin\Responsivas\Utils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class MailService
{
    private static function configureSender(\Symfony\Component\Mime\Email $email): void
    {
        $sender = \Config::getEmailSender();
        $address = trim((string)($sender['email'] ?? ''));
        if ($address !== '') {
            $email->from(new \Symfony\Component\Mime\Address(
                $address,
                (string)($sender['name'] ?? '')
            ));
        }
    }

    public static function handle(): Response
    {
        global $CFG_GLPI;

        \Session::checkLoginUser();

        if (!\Session::haveRight(\User::$rightname, READ)) {
            \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(__('Access denied.', 'responsivas'), false, ERROR);
            return new RedirectResponse(rtrim($CFG_GLPI['root_doc'] ?? '', '/') . '/front/user.php');
        }

/* ============================
 * Modo prueba (mode=test): envía a admin sin PDFs
 * ============================ */
if (($_POST['mode'] ?? '') === 'test') {

   if (!\Session::haveRight(\Config::$rightname, UPDATE)) {
      \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(__('Access denied.', 'responsivas'), false, ERROR);
      return new \Symfony\Component\HttpFoundation\RedirectResponse(Paths::routeUrl('config'));
   }

   $redirect_url = Paths::routeUrl('config');
   $admin_id     = \Session::getLoginUserID();
   global $DB;
   $email_row  = $DB->request([
      'FROM'  => 'glpi_useremails',
      'WHERE' => ['users_id' => $admin_id, 'is_default' => 1],
   ])->current();
   $test_email = trim($email_row['email'] ?? '');

   if (empty($test_email)) {
      \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
         __('Your user does not have an email address registered in GLPI. Add it in your profile.', 'responsivas'),
         false, ERROR
      );
      return new \Symfony\Component\HttpFoundation\RedirectResponse($redirect_url);
   }

   $config = \Config::getConfigurationValues('plugin_responsivas');
   $email_subject_tpl = trim($config['email_subject'] ?? '');
   $email_body_tpl    = trim($config['email_body']    ?? '');
   $email_footer_tpl  = trim($config['email_footer']  ?? '');

   if (empty($email_subject_tpl) || empty($email_body_tpl)) {
      \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
         __('Incomplete email configuration. Configure the subject and body first.', 'responsivas'),
         false, ERROR
      );
      return new \Symfony\Component\HttpFoundation\RedirectResponse($redirect_url);
   }

   $admin_user = new \User();
   $admin_user->getFromDB($admin_id);

   // Valores HTML-escapados: el template ya viene escapado, los vars deben serlo también
   $plainVars = [
      '{nombre}'  => $admin_user->getFriendlyName(),
      '{empresa}' => (string)($config['company_name'] ?? ''),
      '{fecha}'   => (new \DateTime('now', new \DateTimeZone($config['timezone'] ?? date_default_timezone_get())))->format('d/m/Y'),
   ];
   $vars = array_map(static fn(string $value): string => Utils::escape($value), $plainVars);

   // responsivasApplyTemplate: ** * __ en orden correcto, luego sustituye variables
   $email_subject = '[PRUEBA] ' . Utils::applyPlainTemplate($email_subject_tpl, $plainVars);
   $body_safe     = nl2br(Utils::applyTemplate($email_body_tpl, $vars));
   $footer_raw    = Utils::applyTemplate($email_footer_tpl, $vars);
   $footer_safe   = !empty(trim($email_footer_tpl))
      ? '<hr style="margin-top:24px;border:none;border-top:1px solid #ddd;">'
        . '<p style="color:#888;font-size:11px;">' . nl2br($footer_raw) . '</p>'
      : '';

   $notice_safe = htmlspecialchars(
      __('This is a test email generated from the Responsivas plugin configuration. No PDFs are attached.', 'responsivas'),
      ENT_QUOTES, 'UTF-8'
   );

   $body_html = <<<HTML
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"></head>
<body style="font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#333;max-width:600px;margin:0 auto;padding:20px;">
  <p style="background:#fff3cd;border:1px solid #ffc107;border-radius:4px;padding:10px;font-size:12px;color:#856404;">
    ⚠️ {$notice_safe}
  </p>
  <p>{$body_safe}</p>
  {$footer_safe}
</body>
</html>
HTML;

   try {
      $mailer = new \GLPIMailer();
      $email  = $mailer->getEmail();
      self::configureSender($email);
      $email->subject($email_subject);
      $email->to($test_email);
      $email->html($body_html);
      $result = $mailer->send();

      if ($result) {
         \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
            sprintf(__('Test email successfully sent to %s.', 'responsivas'), $test_email),
            false, INFO
         );
      } else {
         \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
            __('The mail server rejected the sending.', 'responsivas'),
            false, ERROR
         );
      }
   } catch (\Throwable $e) {
      \Toolbox::logInFile('responsivas', '[test-mail] ' . $e->getMessage() . "\n");
      \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
         __('Error sending email. Check the GLPI error log for details.', 'responsivas'),
         false, ERROR
      );
   }

   return new \Symfony\Component\HttpFoundation\RedirectResponse($redirect_url);
}

/* ============================
 * Parámetros
 * ============================ */
$user_id = (int)($_POST['users_id'] ?? 0);

$redirect_user = static function (int $uid) use ($CFG_GLPI): \Symfony\Component\HttpFoundation\Response {
   return new \Symfony\Component\HttpFoundation\RedirectResponse(
      rtrim($CFG_GLPI['root_doc'] ?? '', '/') . '/front/user.form.php?id=' . $uid
   );
};

if ($user_id <= 0) {
   \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(__('Invalid user.', 'responsivas'), false, ERROR);
   return new \Symfony\Component\HttpFoundation\RedirectResponse($CFG_GLPI['root_doc'] . '/front/user.php');
}

/* ============================
 * Cargar usuario
 * ============================ */
$user = new \User();
if (!$user->getFromDB($user_id) || !$user->can($user_id, READ)) {
   \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(__('User not found.', 'responsivas'), false, ERROR);
   return $redirect_user($user_id);
}

/* ============================
 * Email del usuario (glpi_useremails, no glpi_users)
 * ============================ */
global $DB;
$email_row  = $DB->request(['FROM' => 'glpi_useremails', 'WHERE' => ['users_id' => $user_id, 'is_default' => 1]])->current();
$user_email = trim($email_row['email'] ?? '');

if (empty($user_email)) {
   \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
      __('The user does not have a registered email address.', 'responsivas'),
      false,
      ERROR
   );
   return $redirect_user($user_id);
}

/* ============================
 * Configuración del plugin
 * ============================ */
$config = \Config::getConfigurationValues('plugin_responsivas');

$email_subject_tpl = trim($config['email_subject'] ?? '');
$email_body_tpl    = trim($config['email_body']    ?? '');
$email_footer_tpl  = trim($config['email_footer']  ?? '');

if (empty($email_subject_tpl) || empty($email_body_tpl)) {
   \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
      __('Incomplete email configuration. Configure the subject and body in the Email tab.', 'responsivas'),
      false,
      ERROR
   );
   return $redirect_user($user_id);
}

/* ============================
 * Sustitución de variables {nombre}, {empresa}, {fecha}
 * ============================ */
// Valores HTML-escapados: el template ya viene escapado, los vars deben serlo también
$plainVars = [
   '{nombre}'  => $user->getFriendlyName(),
   '{empresa}' => (string)($config['company_name'] ?? ''),
   '{fecha}'   => (new \DateTime('now', new \DateTimeZone($config['timezone'] ?? date_default_timezone_get())))->format('d/m/Y'),
];
$vars = array_map(static fn(string $value): string => Utils::escape($value), $plainVars);

// responsivasApplyTemplate: ** * __ en orden correcto, luego sustituye variables
$email_subject = Utils::applyPlainTemplate($email_subject_tpl, $plainVars);

/* ============================
 * Generar PDFs
 * ============================ */
// Selected document types (at least one must be checked)
$send_computers = !empty($_POST['send_computers']);
$send_printers  = !empty($_POST['send_printers']);
$send_phones    = !empty($_POST['send_phones']);

// If none selected, fall back to all (backwards compatibility with direct calls)
if (!$send_computers && !$send_printers && !$send_phones) {
   // Preserve the legacy "send all available documents" behavior without
   // turning an unconfigured phone type into a fatal generation request.
   $send_computers = true;
   $send_printers = true;
   $send_phones = (int)($config['cellphone_type_id'] ?? 0) > 0;
}

try {
   $pdfs = Generator::generateSelected($user_id, [
      'computers' => $send_computers,
      'printers'  => $send_printers,
      'phones'    => $send_phones,
   ]);
} catch (MissingEntityLocationException $e) {
   \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect($e->getMessage(), false, WARNING);
   return $redirect_user($user_id);
} catch (\RuntimeException $e) {
   \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect($e->getMessage(), false, ERROR);
   return $redirect_user($user_id);
} catch (\Throwable $e) {
   \Toolbox::logInFile('responsivas', '[pdf-generation] ' . $e->getMessage() . "\n");
   \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
      __('A responsibility document could not be generated. Check the GLPI error log for details.', 'responsivas'),
      false,
      ERROR
   );
   return $redirect_user($user_id);
}

if (empty($pdfs)) {
   \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
      __('There are no responsibility documents to generate for this user.', 'responsivas'),
      false,
      WARNING
   );
   return $redirect_user($user_id);
}

/* ============================
 * Construir cuerpo HTML del correo
 * ============================ */
// responsivasApplyTemplate: ** * __ en orden correcto, luego sustituye variables
$body_safe   = nl2br(Utils::applyTemplate($email_body_tpl, $vars));
$footer_raw  = Utils::applyTemplate($email_footer_tpl, $vars);
$footer_safe = !empty(trim($email_footer_tpl))
   ? '<hr style="margin-top:24px;border:none;border-top:1px solid #ddd;">'
     . '<p style="color:#888;font-size:11px;">' . nl2br($footer_raw) . '</p>'
   : '';

$count           = count($pdfs);
$attachment_note = sprintf(
   _n('%d responsibility PDF attached.', '%d responsibility PDFs attached.', $count, 'responsivas'),
   $count
);

$body_html = <<<HTML
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"></head>
<body style="font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#333;max-width:600px;margin:0 auto;padding:20px;">
  <p>{$body_safe}</p>
  <p style="color:#555;font-size:12px;margin-top:16px;">{$attachment_note}</p>
  {$footer_safe}
</body>
</html>
HTML;

/* ============================
 * Envío con GLPIMailer
 * ============================ */
try {
   $mailer = new \GLPIMailer();
   $email  = $mailer->getEmail();

   self::configureSender($email);
   $email->subject($email_subject);
   $email->to($user_email);
   $email->html($body_html);

   foreach ($pdfs as $pdf_item) {
      $email->attach($pdf_item['content'], $pdf_item['filename'], 'application/pdf');
   }

   $result = $mailer->send();

   if ($result) {
      \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
         sprintf(__('Email successfully sent to %s.', 'responsivas'), $user_email),
         false,
         INFO
      );

      // Registrar en el historial nativo del usuario en GLPI
      $quien = 'GLPI';
      if ($uid = \Session::getLoginUserID()) {
         $u = new \User();
         if ($u->getFromDB($uid)) $quien = $u->getFriendlyName();
      }
      \Log::history(
         $user_id,
         'User',
         [0, '', sprintf(__('Responsibility documents sent by email to %s by %s (%d PDF).', 'responsivas'), $user_email, $quien, $count)],
         0,
         \Log::HISTORY_LOG_SIMPLE_MESSAGE
      );

   } else {
      \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
         sprintf(__('Error sending email: %s', 'responsivas'), __('The mail server rejected the sending.')),
         false,
         ERROR
      );
   }

} catch (MissingEntityLocationException $e) {
   \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect($e->getMessage(), false, WARNING);
} catch (\Throwable $e) {
   \Toolbox::logInFile('responsivas', '[mail] ' . $e->getMessage() . "\n");
   \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
      __('Error sending email. Check the GLPI error log for details.', 'responsivas'),
      false,
      ERROR
   );
}

/* ============================
 * Redirigir al perfil del usuario
 * ============================ */
return $redirect_user($user_id);
    }
}
