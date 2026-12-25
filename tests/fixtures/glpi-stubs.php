<?php
declare(strict_types=1);

/**
 * Tiny GLPI test doubles for isolated plugin tests.
 * These are loaded only by the development test bootstrap, never by GLPI.
 */

namespace Glpi {
    if (!class_exists(Event::class, false)) {
        final class Event
        {
            public static array $entries = [];

            public static function log(mixed ...$arguments): void
            {
                self::$entries[] = $arguments;
            }
        }
    }
}

namespace Glpi\Controller {
    if (!class_exists(AbstractController::class, false)) {
        class AbstractController
        {
        }
    }
}

namespace Glpi\Exception\Http {
    if (!class_exists(AccessDeniedHttpException::class, false)) {
        class AccessDeniedHttpException extends \RuntimeException
        {
        }
    }
}

namespace Symfony\Component\Routing\Attribute {
    if (!class_exists(Route::class, false)) {
        #[\Attribute(\Attribute::TARGET_METHOD)]
        final class Route
        {
            public function __construct(string $path, mixed ...$options)
            {
            }
        }
    }
}

namespace {
    // TCPDF is supplied by GLPI in production. The test suite only needs the
    // parent symbol to load PDF and exercise its pure formatting helper.
    if (!class_exists(TCPDF::class, false)) {
        class TCPDF
        {
        }
    }

    if (!function_exists('__')) {
        function __(string $message, ?string $domain = null): string
        {
            return $message;
        }
    }

    if (!class_exists(CommonGLPI::class, false)) {
        class CommonGLPI
        {
        }
    }

    if (!class_exists(CommonDBTM::class, false)) {
        class CommonDBTM extends CommonGLPI
        {
            public static array $records = [];
            public array $fields = [];
            private bool $testViewable = false;

            public function getFromDB(int $id): bool
            {
                if (!isset(static::$records[$id])) {
                    return false;
                }

                $record = static::$records[$id];
                $this->fields = $record['fields'] ?? [];
                $this->testViewable = (bool)($record['viewable'] ?? false);

                return true;
            }

            public function canView(): bool
            {
                return $this->testViewable;
            }

            public function can(int $id, int $right): bool
            {
                return (bool)(static::$records[$id]['can_read'] ?? static::$records[$id]['viewable'] ?? false);
            }

            public function find(array $criteria = []): array
            {
                $matches = [];
                foreach (static::$records as $id => $record) {
                    $fields = $record['fields'] ?? [];
                    $fields['id'] ??= (int)$id;
                    $visible = true;
                    foreach ($criteria as $key => $value) {
                        if (($fields[$key] ?? null) != $value) {
                            $visible = false;
                            break;
                        }
                    }
                    if ($visible) {
                        $matches[] = $fields;
                    }
                }
                return $matches;
            }
        }
    }

    if (!class_exists(Computer::class, false)) {
        class Computer extends CommonDBTM {}
    }

    if (!class_exists(Printer::class, false)) {
        class Printer extends CommonDBTM {}
    }

    if (!class_exists(Phone::class, false)) {
        class Phone extends CommonDBTM {}
    }

    if (!class_exists(Entity::class, false)) {
        class Entity extends CommonDBTM
        {
            public static array $records = [];
        }
    }

    if (!class_exists(User::class, false)) {
        class User extends CommonDBTM
        {
            public static string $rightname = 'user';
            public static array $canCalls = [];

            public function can(int $id, int $right): bool
            {
                self::$canCalls[] = [$id, $right];

                return parent::can($id, $right);
            }
        }
    }

    if (!class_exists(Session::class, false)) {
        final class Session
        {
            public static int $activeEntity = 1;
            public static array $allowedEntities = [1];
            public static array $messages = [];
            public static bool $readAllowed = true;

            public static function checkLoginUser(): void
            {
            }

            public static function haveRight(mixed $rightName, int $right): bool
            {
                return self::$readAllowed;
            }

            public static function addMessageAfterRedirect(string $message, bool $force = false, int $type = 0): void
            {
                self::$messages[] = [$message, $force, $type];
            }

            public static function getActiveEntity(): int
            {
                return self::$activeEntity;
            }

            public static function haveAccessToEntity(int $entityId): bool
            {
                return in_array($entityId, self::$allowedEntities, true);
            }
        }
    }

    if (!defined('READ')) {
        define('READ', 1);
    }
    if (!defined('INFO')) {
        define('INFO', 1);
    }
    if (!defined('ERROR')) {
        define('ERROR', 2);
    }

    if (!class_exists(Config::class, false)) {
        final class Config
        {
            public static array $values = [];

            public static function getConfigurationValues(string $context): array
            {
                return self::$values[$context] ?? [];
            }

            public static function setConfigurationValues(string $context, array $values): void
            {
                self::$values[$context] = array_merge(
                    self::$values[$context] ?? [],
                    $values
                );
            }
        }
    }
}


namespace Symfony\Component\HttpFoundation {
    if (!class_exists(HeaderBag::class, false)) {
        final class HeaderBag
        {
            private array $values = [];

            public function set(string $key, string $value): void
            {
                $this->values[strtolower($key)] = $value;
            }

            public function get(string $key, mixed $default = null): mixed
            {
                return $this->values[strtolower($key)] ?? $default;
            }
        }
    }

    if (!class_exists(Response::class, false)) {
        class Response
        {
            public mixed $headers = [];

            public function __construct(
                public string $content = '',
                public int $statusCode = 200,
                mixed $headers = []
            ) {
                $this->headers = $headers;
            }
        }
    }

    if (!class_exists(Request::class, false)) {
        class Request
        {
        }
    }

    if (!class_exists(BinaryFileResponse::class, false)) {
        class BinaryFileResponse extends Response
        {
            public function __construct(public string $file)
            {
                parent::__construct('', 200, new HeaderBag());
            }

            public function setContentDisposition(string $disposition, string $filename): void
            {
            }

            public function getFile(): string
            {
                return $this->file;
            }
        }
    }

    if (!class_exists(RedirectResponse::class, false)) {
        class RedirectResponse extends Response
        {
            public function __construct(string $url, int $status = 302)
            {
                parent::__construct('', $status, ['Location' => $url]);
            }
        }
    }
}
