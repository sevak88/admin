<?php

namespace WebtopUs\Admin\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use WebtopUs\Admin\Admin;

class PluginAssetController
{
    /**
     * Serve a registered plugin file, so a plugin in vendor needs no publish step.
     */
    public function __invoke(Admin $admin, string $type, string $name): BinaryFileResponse
    {
        $path = $admin->pluginAssetPath($type, $name) ?? abort(404);

        return response()->file($path, [
            'Content-Type' => $type === 'scripts' ? 'text/javascript' : 'text/css',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }
}
