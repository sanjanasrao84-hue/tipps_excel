<?php
// Which web address opens which tenant. config.php, tenants.php and tenantmanager.php share these functions.
//
// <tenantsroot>/.domains.json, written by the Tenant Manager (Edit domains): {"slug": ["main.example.com", "www.example.com"]}.
// A tenant's first domain is its address (Moodle's wwwroot); the others forward to it. A tenant not in the file can have
// defaults in config-local.php: $tenantdomains = ['tipps' => ['tipps.example.com']]. Without either, the tenant is at
// <slug>.<basedomain> when $basedomain is set (as before), else it has no address yet.

/** Every tenant's domains, by slug: the file, else config-local.php's $tenantdomains. */
function tenant_domains_all(): array {
    global $tenantsroot, $tenantdomains;
    $file = json_decode((string)@file_get_contents("$tenantsroot/.domains.json"), true);
    return (is_array($file) ? $file : []) + (is_array($tenantdomains ?? null) ? $tenantdomains : []);
}

/** A tenant's domains, its address first (empty: none set). */
function tenant_domains(string $slug): array {
    return array_values(tenant_domains_all()[$slug] ?? []);
}

/** The host name of a tenant's address. */
function tenant_host(string $slug): string {
    global $basedomain;
    // ponytail: '.invalid' only for tenants with no domain and no $basedomain, which no browser can open anyway.
    return tenant_domains($slug)[0] ?? (($basedomain ?? '') !== '' ? "$slug.$basedomain" : "$slug.invalid");
}

/** The tenant a host name (port left out) belongs to, or null. */
function tenant_for_host(string $host): ?string {
    $host = strtolower(preg_replace('/:\d+$/', '', $host));
    foreach (tenant_domains_all() as $slug => $domains) {
        if (in_array($host, $domains, true)) {
            return (string)$slug;
        }
    }
    return null;
}

/**
 * Cleans the domains typed for a tenant (one per line, or separated by commas or spaces): lower case, no http:// or
 * path, no duplicates.
 *
 * @return string[]|string the domains, or what is wrong with them
 */
function tenant_domains_parse(string $slug, string $text): array|string {
    global $mainhost, $basedomain;
    $domains = [];
    foreach (preg_split('/[\s,]+/', strtolower(trim($text)), -1, PREG_SPLIT_NO_EMPTY) as $domain) {
        $domain = preg_replace('~^[a-z]+://|[/?#].*$|\.$~', '', $domain);
        if (!preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $domain)) {
            return "\"$domain\" is not a domain name. Write it like tippsexcel.com or learn.example.org.";
        }
        if ($domain === strtolower(preg_replace('/:\d+$/', '', $mainhost ?? $basedomain ?? ''))) {
            return "$domain is the main site's own address.";
        }
        $owner = tenant_for_host($domain);
        if ($owner !== null && $owner !== $slug) {
            return "$domain is already used by the tenant \"$owner\".";
        }
        $domains[$domain] = true;
    }
    return array_keys($domains);
}

/** Saves a tenant's domains. None: no address (a default in config-local.php no longer applies); null: forget the tenant. */
function tenant_domains_save(string $slug, ?array $domains): void {
    global $tenantsroot;
    $file = "$tenantsroot/.domains.json";
    $lock = fopen("$file.lock", 'c');
    flock($lock, LOCK_EX);
    $all = json_decode((string)@file_get_contents($file), true);
    $all = is_array($all) ? $all : [];
    if ($domains === null) {
        unset($all[$slug]);
    } else {
        $all[$slug] = array_values($domains);
    }
    ksort($all);
    // Written whole, then renamed over the old one: a page being opened never reads half a file.
    file_put_contents("$file.tmp", json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    rename("$file.tmp", $file);
    flock($lock, LOCK_UN);
    fclose($lock);
}
