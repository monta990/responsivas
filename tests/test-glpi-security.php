<?php

declare(strict_types=1);

use Glpi\Http\CsrfChecker;
use Glpi\Security\ContentSecurityPolicy\CspState;
use Glpi\Security\ContentSecurityPolicy\NonceContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Runtime smoke tests against the actual GLPI core checkout used by CI.
 *
 * Usage:
 *   php tests/test-glpi-security.php /path/to/glpi
 *
 * This exercises the real GLPI 12/13 CsrfChecker and verifies the expected
 * CSP API shape on GLPI 11/12/13. It is not a full browser/database E2E test.
 */
$glpiRoot = realpath($argv[1] ?? '');
if ($glpiRoot === false || !is_file($glpiRoot . '/vendor/autoload.php')) {
    fwrite(STDERR, "A GLPI checkout with vendor/autoload.php is required.\n");
    exit(2);
}

require_once $glpiRoot . '/vendor/autoload.php';
require_once $glpiRoot . '/src/autoload/constants.php';

if (!defined('GLPI_VERSION')) {
    throw new RuntimeException('The selected GLPI checkout did not define GLPI_VERSION.');
}

$nonceContextAvailable = class_exists(NonceContext::class);
if (!$nonceContextAvailable) {
    throw new RuntimeException('GLPI must expose NonceContext on all supported/tested core branches.');
}

$cspStateAvailable = class_exists(CspState::class);
$glpiMajorVersion = (int) explode('.', (string) GLPI_VERSION, 2)[0];
$expectedCspState = $glpiMajorVersion < 13;
if ($cspStateAvailable !== $expectedCspState) {
    throw new RuntimeException(sprintf(
        'Unexpected CspState availability on GLPI %s: expected %s, got %s.',
        GLPI_VERSION,
        $expectedCspState ? 'available' : 'removed',
        $cspStateAvailable ? 'available' : 'missing',
    ));
}

if (version_compare((string) GLPI_VERSION, '12.0.0', '>=')) {
    if (!class_exists(CsrfChecker::class)) {
        throw new RuntimeException('GLPI 12+ must expose its framework CsrfChecker.');
    }

    $checker = new CsrfChecker();
    $request = static function (string $fetchSite): Request {
        $request = Request::create(
            'https://glpi.example/plugins/responsivas/computer',
            'POST',
        );
        $request->headers->set('Host', 'glpi.example');
        $request->headers->set('Sec-Fetch-Site', $fetchSite);
        return $request;
    };

    if (!$checker->isRequestSafeFromCSRF($request('same-origin'))) {
        throw new RuntimeException('GLPI core rejected a same-origin POST request.');
    }
    if ($checker->isRequestSafeFromCSRF($request('cross-site'))) {
        throw new RuntimeException('GLPI core accepted a cross-site POST request.');
    }
    if ($checker->isRequestSafeFromCSRF($request('same-site'))) {
        throw new RuntimeException('GLPI core accepted a same-site cross-origin POST request.');
    }

    $originFallback = Request::create(
        'https://glpi.example/plugins/responsivas/computer',
        'POST',
    );
    $originFallback->headers->set('Host', 'glpi.example');
    $originFallback->headers->set('Origin', 'https://glpi.example');
    if (!$checker->isRequestSafeFromCSRF($originFallback)) {
        throw new RuntimeException('GLPI core rejected a same-origin POST using the Origin fallback.');
    }

    $crossOriginFallback = Request::create(
        'https://glpi.example/plugins/responsivas/computer',
        'POST',
    );
    $crossOriginFallback->headers->set('Host', 'glpi.example');
    $crossOriginFallback->headers->set('Origin', 'https://attacker.example');
    if ($checker->isRequestSafeFromCSRF($crossOriginFallback)) {
        throw new RuntimeException('GLPI core accepted a cross-origin POST using the Origin fallback.');
    }
}

fwrite(
    STDOUT,
    sprintf(
        "GLPI %s security smoke test passed: NonceContext present, CspState %s, %s.\n",
        GLPI_VERSION,
        $cspStateAvailable ? 'present' : 'removed',
        version_compare((string) GLPI_VERSION, '12.0.0', '>=')
            ? 'core CSRF checker accepts same-origin and rejects cross-origin POSTs'
            : 'legacy CSRF core generation detected',
    ),
);
