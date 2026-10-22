<?php

if (!function_exists('p2p_version')) {
    /**
     * Returns the ecosystem version defined in the root VERSION file.
     */
    function p2p_version(): string
    {
        $versionFile = ROOTPATH . 'VERSION';
        if (is_file($versionFile)) {
            $ver = trim((string) file_get_contents($versionFile));
            if (!empty($ver)) {
                return $ver;
            }
        }
        return '2.1.0';
    }
}

if (!function_exists('p2p_version_data')) {
    /**
     * Returns full version metadata including compatibility information.
     */
    function p2p_version_data(): array
    {
        return [
            'version'            => p2p_version(),
            'api_version'        => 'v1',
            'min_client_version' => '2.0.0',
            'min_server_version' => '2.0.0',
            'release_date'       => '2026-10-22',
            'ecosystem'          => 'P2P Copier',
        ];
    }
}
