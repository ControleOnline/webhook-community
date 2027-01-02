<?php

declare(strict_types=1);

namespace App\Webhook;

/**
 * Receiver settings (names in controleonline/integration webhook-receiver/src/bootstrap.php): real environment
 * first, then the config.php outside the docroot (WEBHOOK_RECEIVER_CONFIG, default <home>/config.php, the folder
 * above this app). Same precedence as the receiver's own settings(), which only looks next to its package.
 */
final class Settings
{
    /** @var array<string, mixed>|null */
    private ?array $file = null;

    public function __construct(
        private readonly ?string $configFile,
        private readonly string $projectDir,
    ) {
    }

    /** @return \Closure(string $name): string */
    public function env(): \Closure
    {
        if ($this->file === null) {
            $path = (string) $this->configFile !== '' ? (string) $this->configFile : \dirname($this->projectDir) . '/config.php';
            $this->file = is_file($path) ? (array) (require $path) : [];
        }
        $file = $this->file;

        return static function (string $name) use ($file): string {
            foreach ([$_SERVER[$name] ?? null, $_ENV[$name] ?? null, getenv($name)] as $value) {
                if (is_scalar($value) && (string) $value !== '') {
                    return trim((string) $value);
                }
            }

            return trim((string) ($file[$name] ?? ''));
        };
    }

    public function enabled(): bool
    {
        return in_array(strtolower(($this->env())('WEBHOOK_RECEIVER_ENABLED')), ['1', 'true', 'yes', 'on'], true);
    }
}
