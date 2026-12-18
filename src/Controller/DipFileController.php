<?php
namespace OmekaDipViewer\Controller;

use OmekaDipViewer\Media\DipPackageMedia;
use OmekaDipViewer\Service\DipCatalogPolicy;
use OmekaDipViewer\Service\DipIndexService;
use OmekaDipViewer\Service\DipPreviewCache;
use OmekaDipViewer\Service\DipS3ObjectStore;
use Laminas\Http\Response\Stream as StreamResponse;
use Laminas\Mvc\Controller\AbstractActionController;

class DipFileController extends AbstractActionController
{
    public function streamAction()
    {
        $mediaId = (int) $this->params('media_id');
        $fileKey = (string) $this->params('file_key');
        $variant = (string) $this->params()->fromQuery('variant', 'original');

        return $this->streamDipFile($mediaId, $fileKey, $variant);
    }

    /**
     * ARK component path: ark:/NAAN/{item_id}/{dip_media_id}/{file_key}[.{variant}].
     */
    public function streamFromArkAction()
    {
        $naan = (string) $this->params('naan');
        $configuredNaan = (string) $this->settings()->get('ark_naan');
        if ($configuredNaan === '' || $naan !== $configuredNaan) {
            return $this->getResponse()->setStatusCode(404);
        }

        $itemId = (int) $this->params('name');
        $mediaId = (int) $this->params('media_id');
        $fileKeyParam = (string) $this->params('file_key');

        [$fileKey, $variant] = $this->parseFileKeyAndVariant($fileKeyParam);
        if ($fileKey === '') {
            return $this->getResponse()->setStatusCode(404);
        }

        try {
            $item = $this->api()->read('items', $itemId)->getContent();
        } catch (\Exception $e) {
            return $this->getResponse()->setStatusCode(404);
        }

        if (!$this->canReadItem($item)) {
            return $this->getResponse()->setStatusCode(404);
        }

        $mediaOnItem = false;
        foreach ($item->media() as $media) {
            if ((int) $media->id() === $mediaId) {
                $mediaOnItem = true;
                break;
            }
        }
        if (!$mediaOnItem) {
            return $this->getResponse()->setStatusCode(404);
        }

        return $this->streamDipFile($mediaId, $fileKey, $variant);
    }

    /**
     * @return array{0: string, 1: string} file key and variant (original|access|…)
     */
    protected function parseFileKeyAndVariant(string $fileKeyParam): array
    {
        if (preg_match('/^([A-Za-z0-9_]+)\.([a-z][a-z0-9_]*)$/', $fileKeyParam, $matches)) {
            return [$matches[1], $matches[2]];
        }

        return [$fileKeyParam, 'original'];
    }

    protected function canReadItem($item): bool
    {
        if ($item->isPublic()) {
            return true;
        }

        return (bool) $item->userIsAllowed('read');
    }

    protected function streamDipFile(int $mediaId, string $fileKey, string $variant)
    {
        try {
            $media = $this->api()->read('media', $mediaId)->getContent();
        } catch (\Exception $e) {
            return $this->getResponse()->setStatusCode(404);
        }

        if (!$media->isPublic() && !$media->userIsAllowed('read')) {
            $item = $media->item();
            if (!$item || !$this->canReadItem($item)) {
                return $this->getResponse()->setStatusCode(404);
            }
        }

        if (!DipPackageMedia::isDipPackage($media->renderer())) {
            return $this->getResponse()->setStatusCode(404);
        }

        $services = $this->getEvent()->getApplication()->getServiceManager();
        /** @var DipIndexService $indexService */
        $indexService = $services->get(DipIndexService::class);
        $s3Location = $indexService->resolveS3Location($media);
        if ($s3Location === null) {
            return $this->getResponse()->setStatusCode(500);
        }

        /** @var DipCatalogPolicy $catalogPolicy */
        $catalogPolicy = $services->get(DipCatalogPolicy::class);

        if ($variant === 'thumb') {
            return $this->streamPackagedThumbnail(
                $media,
                $mediaId,
                $fileKey,
                $s3Location['bucket'],
                $s3Location['prefix'],
                $indexService,
                $services
            );
        }

        if ($catalogPolicy->isPreservationDump($media)) {
            $manifest = $indexService->getPreviewManifest($media);
            if ($variant === 'scan') {
                // Listed scans are the only dump payload served; game data never is.
                $scanInner = $catalogPolicy->resolveScanPayloadInnerPath($manifest, $fileKey);
                if ($scanInner === null) {
                    return $this->getResponse()->setStatusCode(404);
                }

                return $this->sendS3ObjectResponse(
                    $s3Location['bucket'],
                    $s3Location['prefix'],
                    $scanInner,
                    $this->scanMime($scanInner),
                    $catalogPolicy->galleryLabel($manifest, $fileKey),
                    $services
                );
            }
            $previewInner = $catalogPolicy->resolveManifestPreviewInnerPath($manifest, $fileKey, $variant);
            if ($previewInner === null) {
                return $this->getResponse()->setStatusCode(404);
            }
            $mime = str_ends_with(strtolower($previewInner), '.png') ? 'image/png' : 'image/jpeg';
            $label = $fileKey === 'menu' ? $catalogPolicy->galleryLabel($manifest, $fileKey) : $fileKey;

            return $this->sendS3ObjectResponse(
                $s3Location['bucket'],
                $s3Location['prefix'],
                $previewInner,
                $mime,
                $label,
                $services
            );
        }

        $entry = $indexService->getFileEntry($media, $fileKey);
        if (!$entry) {
            return $this->getResponse()->setStatusCode(404);
        }

        $innerPath = $entry['inner_path'];
        $mime = $entry['mime'] ?? 'application/octet-stream';
        $label = $entry['label'];
        $sizeHint = (int) ($entry['size'] ?? 0);

        if ($variant === 'display') {
            // Packaged display preview (contact sheet of a video, converted image) of a non-dump package.
            $previewInner = $catalogPolicy->resolveManifestPreviewInnerPath(
                $indexService->getPreviewManifest($media),
                $fileKey,
                'display'
            );
            if ($previewInner === null) {
                return $this->getResponse()->setStatusCode(404);
            }

            return $this->sendS3ObjectResponse(
                $s3Location['bucket'],
                $s3Location['prefix'],
                $previewInner,
                str_ends_with(strtolower($previewInner), '.png') ? 'image/png' : 'image/jpeg',
                $label,
                $services
            );
        }
        if ($variant === 'original' && ($entry['download'] ?? true) === false) {
            return $this->getResponse()->setStatusCode(404);
        }
        if ($variant === 'access') {
            if (empty($entry['access_inner_path'])) {
                return $this->getResponse()->setStatusCode(404);
            }
            $innerPath = $entry['access_inner_path'];
            $mime = $entry['access_mime'] ?? 'video/mp4';
            $sizeHint = (int) ($entry['access_size'] ?? 0);
            if (!empty($entry['access_label'])) {
                $label = $entry['access_label'];
            }
        } elseif ($variant !== 'original') {
            return $this->getResponse()->setStatusCode(404);
        }

        return $this->sendS3ObjectResponse(
            $s3Location['bucket'],
            $s3Location['prefix'],
            $innerPath,
            $mime,
            $label,
            $services
        );
    }

    protected function scanMime(string $innerPath): string
    {
        return match (strtolower(pathinfo($innerPath, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'tif', 'tiff' => 'image/tiff',
            default => 'application/octet-stream',
        };
    }

    protected function sendS3ObjectResponse(
        string $bucket,
        string $prefix,
        string $innerPath,
        string $mime,
        string $label,
        $services
    ) {
        /** @var DipS3ObjectStore $s3 */
        $s3 = $services->get(DipS3ObjectStore::class);
        try {
            $size = $s3->headContentLength($prefix, $innerPath, $bucket);
        } catch (\Throwable $e) {
            return $this->getResponse()->setStatusCode(404);
        }

        $start = null;
        $end = null;
        $rangeHeader = $this->getRequest()->getHeader('Range');
        $rangeValue = $rangeHeader ? $rangeHeader->getFieldValue() : '';
        if ($rangeValue !== '' && preg_match('/bytes=(\d+)-(\d*)/', $rangeValue, $matches)) {
            $start = (int) $matches[1];
            $end = $matches[2] === '' ? $size - 1 : min((int) $matches[2], $size - 1);
            if ($start > $end || $start >= $size) {
                $response = $this->getResponse();
                $response->setStatusCode(416);
                $response->getHeaders()->addHeaderLine('Content-Range', 'bytes */' . $size);

                return $response;
            }
        }

        // Stream from S3 instead of building the body in memory: files can be far larger than
        // PHP's memory limit (a 128 MB press kit PDF returned 500).
        try {
            $stream = $s3->openObjectStream($prefix, $innerPath, $start, $end, $bucket);
        } catch (\Throwable $e) {
            return $this->getResponse()->setStatusCode(404);
        }
        $length = $start === null ? $size : $end - $start + 1;
        $response = new StreamResponse();
        $response->setStream($stream);
        $response->setContentLength($length);
        $response->setCleanup(true);
        $response->getHeaders()
            ->addHeaderLine('Content-Type', $mime)
            ->addHeaderLine('Accept-Ranges', 'bytes')
            ->addHeaderLine('Cache-Control', 'public, max-age=86400, immutable')
            ->addHeaderLine('Content-Disposition', 'inline; filename="' . addslashes($label) . '"')
            ->addHeaderLine('Content-Length', (string) $length);
        if ($start !== null) {
            $response->setStatusCode(206);
            $response->getHeaders()->addHeaderLine('Content-Range', "bytes $start-$end/$size");
        }

        return $response;
    }

    protected function streamPackagedThumbnail(
        $media,
        int $mediaId,
        string $fileKey,
        string $s3Bucket,
        string $s3Prefix,
        DipIndexService $indexService,
        $services
    ) {
        $manifest = $indexService->getPreviewManifest($media);
        $innerPath = is_array($manifest) ? ($manifest['grid'][$fileKey] ?? null) : null;
        if (!is_string($innerPath) || $innerPath === '') {
            return $this->getResponse()->setStatusCode(404);
        }

        /** @var DipPreviewCache $previewCache */
        $previewCache = $services->get(DipPreviewCache::class);
        $cachePath = $previewCache->packagedExtractPath($mediaId, $innerPath);
        if (!is_readable($cachePath)) {
            try {
                /** @var DipS3ObjectStore $s3 */
                $s3 = $services->get(DipS3ObjectStore::class);
                $bytes = $s3->getObject($s3Prefix, $innerPath, $s3Bucket);
                $dir = dirname($cachePath);
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                file_put_contents($cachePath, $bytes);
            } catch (\Throwable $e) {
                return $this->getResponse()->setStatusCode(404);
            }
        }

        $response = $this->getResponse();
        $response->getHeaders()
            ->addHeaderLine('Content-Type', 'image/jpeg')
            ->addHeaderLine('Content-Length', (string) filesize($cachePath))
            ->addHeaderLine('Cache-Control', 'public, max-age=86400, immutable')
            ->addHeaderLine('Content-Disposition', 'inline; filename="' . addslashes(basename($innerPath)) . '"');
        $response->setContent(file_get_contents($cachePath) ?: '');

        return $response;
    }
}
