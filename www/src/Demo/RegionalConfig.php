<?php

namespace App\Demo;

final class RegionalConfig
{
    /** @return list<string> */
    public static function hosts(string $domain, string $json): array
    {
        $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        if (1 !== ($data['version'] ?? null) || !is_array($data['cities'] ?? null) || !array_is_list($data['cities'])
            || !is_array($data['variables'] ?? null) || !array_is_list($data['variables'])
            || !filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new \InvalidArgumentException('Invalid multiregion configuration or demo domain.');
        }

        $hosts = [$domain];
        $seen = [];
        $defaults = 0;
        foreach ($data['cities'] as $city) {
            $slug = $city['subdomain'] ?? null;
            $main = $city['default'] ?? null;
            $active = $city['active'] ?? true;
            if (!is_bool($main) || !is_bool($active) || !is_string($slug) || isset($seen[$slug])
                || ($main && !$active) || (!$main && '' === $slug)
                || ('' !== $slug && (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)
                    || in_array($slug, ['www', 'admin', 'api', 'mail', 'ftp'], true)
                    || !filter_var($slug.'.'.$domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)))) {
                throw new \InvalidArgumentException('Invalid city, duplicate subdomain or inactive main city.');
            }
            $seen[$slug] = true;
            $defaults += (int) $main;
            if ($active && '' !== $slug) {
                $hosts[] = $slug.'.'.$domain;
            }
        }
        if (1 !== $defaults) {
            throw new \InvalidArgumentException('Expected one default city.');
        }

        return $hosts;
    }

    public static function rule(string $domain, string $json): string
    {
        return implode(' || ', array_map(static fn (string $host): string => "Host(`$host`)", self::hosts($domain, $json)));
    }
}
