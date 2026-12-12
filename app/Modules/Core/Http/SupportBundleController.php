<?php

namespace App\Modules\Core\Http;

use App\Support\Monitoring\SupportBundle;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Downloads the support bundle (P18): health, versions, redacted logs. */
class SupportBundleController
{
    public function __invoke(SupportBundle $bundle): BinaryFileResponse
    {
        $path = $bundle->build();
        activity('security')->event('exported')->log('Downloaded the support bundle');

        return response()->download($path, 'iproduction-support-'.now()->format('Y-m-d-His').'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }
}
