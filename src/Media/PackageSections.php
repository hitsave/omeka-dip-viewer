<?php
namespace OmekaDipViewer\Media;

/**
 * Items with several press packages: number them oldest first, and describe each in one line
 * (top folder, date added, file count, size) so visitors can tell them apart.
 */
class PackageSections
{
    /**
     * Number the press packages on an item, oldest media first. Disc contents are not numbered.
     *
     * @param array<int, string> $kindsByMediaId media id => DipBrowsePreviewService::packageKind()
     * @return array<int, int> media id => 1-based number; empty when the item has fewer than 2 packages
     */
    public static function numberPackages(array $kindsByMediaId): array
    {
        $ids = [];
        foreach ($kindsByMediaId as $id => $kind) {
            if ($kind === 'package') {
                $ids[] = (int) $id;
            }
        }
        if (count($ids) < 2) {
            return [];
        }
        sort($ids);
        $numbers = [];
        foreach ($ids as $i => $id) {
            $numbers[$id] = $i + 1;
        }
        return $numbers;
    }

    /**
     * Media in display order: numbered packages first, oldest first, then the rest in their order.
     *
     * @param list<object> $media objects with id()
     * @param array<int, int> $numbers from numberPackages()
     * @return list<object>
     */
    public static function orderMedia(array $media, array $numbers): array
    {
        if (!$numbers) {
            return $media;
        }
        $numbered = [];
        $rest = [];
        foreach ($media as $m) {
            $id = (int) $m->id();
            if (isset($numbers[$id])) {
                $numbered[$numbers[$id]] = $m;
            } else {
                $rest[] = $m;
            }
        }
        ksort($numbered);
        return array_merge(array_values($numbered), $rest);
    }

    /**
     * The package's own top folder (the folder it was ingested from), when all files sit under one.
     */
    public static function folderLabel(?array $tree): ?string
    {
        if (!$tree || !empty($tree['files']) || count($tree['children'] ?? []) !== 1) {
            return null;
        }
        $only = reset($tree['children']);
        $name = trim((string) ($only['name'] ?? ''));
        return $name === '' ? null : $name;
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes < 1000) {
            return $bytes . ' B';
        }
        $units = ['KB', 'MB', 'GB', 'TB'];
        $value = $bytes / 1000;
        $unit = 0;
        while ($value >= 1000 && $unit < count($units) - 1) {
            $value /= 1000;
            $unit++;
        }
        return ($value < 10 ? number_format($value, 1) : number_format($value, 0)) . ' ' . $units[$unit];
    }
}
