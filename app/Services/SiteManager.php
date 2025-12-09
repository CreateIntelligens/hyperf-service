<?php

declare(strict_types=1);

namespace App\Services;

use Hyperf\Contract\ConfigInterface;
use Psr\Log\LoggerInterface;

/**
 * SiteManager: manage multi-site metadata and DB connection mapping.
 *
 * Config path: sites.sites (see config/autoload/sites.php)
 * Each site has shape:
 * - key (string): site code, e.g. 'A'
 * - connection (string): database connection name in databases.php
 * - enabled (bool): whether this site participates in aggregation
 * - meta (array): arbitrary metadata (labels, weights, etc.)
 */
class SiteManager
{
    public function __construct(
        private readonly ConfigInterface $config,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Get all sites (including disabled).
     * @return array<string, array{connection:string, enabled:bool, meta:array}>
     */
    public function all(): array
    {
        $sites = (array) $this->config->get('sites.sites', []);
        return $this->normalize($sites);
    }

    /**
     * Get only enabled sites.
     * @return array<string, array{connection:string, enabled:bool, meta:array}>
     */
    public function enabled(): array
    {
        return array_filter($this->all(), static fn ($s) => (bool) ($s['enabled'] ?? false));
    }

    /**
     * Get a site by code. Returns null if not found.
     * @param string $code
     * @return array{connection:string, enabled:bool, meta:array}|null
     */
    public function get(string $code): ?array
    {
        $sites = $this->all();
        return $sites[$code] ?? null;
    }

    /**
     * Is a site enabled?
     */
    public function isEnabled(string $code): bool
    {
        $site = $this->get($code);
        return $site !== null && (bool) ($site['enabled'] ?? false);
    }

    /**
     * Get the database connection name for a site.
     * Throws if the site is missing or disabled when $requireEnabled = true.
     */
    public function getConnection(string $code, bool $requireEnabled = false): string
    {
        $site = $this->get($code);
        if ($site === null) {
            throw new \InvalidArgumentException("Unknown site: {$code}");
        }
        if ($requireEnabled && ! ($site['enabled'] ?? false)) {
            throw new \RuntimeException("Site {$code} is disabled");
        }
        $conn = (string) ($site['connection'] ?? '');
        if ($conn === '') {
            throw new \RuntimeException("Site {$code} has no 'connection' configured");
        }
        return $conn;
    }

    /**
     * Validate that all referenced connections exist in databases.php (optional best-effort).
     * Returns list of problems (empty = OK).
     *
     * @param array<string> $definedConnections A whitelist of valid connection names.
     * @return array<string, string> Map siteCode => error message
     */
    public function validateConnections(array $definedConnections): array
    {
        $problems = [];
        $sites = $this->all();
        $defined = array_flip($definedConnections);
        foreach ($sites as $code => $site) {
            $conn = (string) ($site['connection'] ?? '');
            if ($conn === '' || ! isset($defined[$conn])) {
                $problems[$code] = "Unknown connection '{$conn}' for site '{$code}'";
            }
        }
        return $problems;
    }

    /**
     * Helper to normalize config array shape.
     * @param array<string, mixed> $sites
     * @return array<string, array{connection:string, enabled:bool, meta:array}>
     */
    private function normalize(array $sites): array
    {
        $out = [];
        foreach ($sites as $code => $cfg) {
            if (! is_array($cfg)) {
                // skip invalid entries silently
                continue;
            }
            $out[(string) $code] = [
                'connection' => (string) ($cfg['connection'] ?? ''),
                'enabled' => (bool) ($cfg['enabled'] ?? true),
                'meta' => (array) ($cfg['meta'] ?? []),
            ];
        }
        return $out;
    }
}
