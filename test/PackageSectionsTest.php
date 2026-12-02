<?php
declare(strict_types=1);

use OmekaDipViewer\Media\PackageSections;

require dirname(__DIR__) . '/vendor/autoload.php';

// Items with several press packages number them oldest first; disc contents and lone packages get no number.
assert(PackageSections::numberPackages([44841 => 'package', 26750 => 'package']) === [26750 => 1, 44841 => 2]);
assert(PackageSections::numberPackages([28 => 'package', 29 => 'disc-contents']) === []);
assert(PackageSections::numberPackages([26 => 'package']) === []);
assert(PackageSections::numberPackages([5 => 'package', 9 => 'disc-contents', 3 => 'package']) === [3 => 1, 5 => 2]);

$media = fn (int $id) => new class ($id) {
    public function __construct(private int $id) {}
    public function id(): int { return $this->id; }
};
$order = array_map(fn ($m) => $m->id(), PackageSections::orderMedia(
    [$media(44841), $media(26750), $media(30000)],
    [26750 => 1, 44841 => 2]
));
assert($order === [26750, 44841, 30000]);
$order = array_map(fn ($m) => $m->id(), PackageSections::orderMedia([$media(9), $media(3)], []));
assert($order === [9, 3]);

// Top folder: only when every file sits under a single folder.
assert(PackageSections::folderLabel(['name' => '/', 'files' => [], 'children' => ['88_Heroes' => ['name' => '88_Heroes']]]) === '88_Heroes');
assert(PackageSections::folderLabel(['name' => '/', 'files' => ['f0'], 'children' => ['a' => ['name' => 'a']]]) === null);
assert(PackageSections::folderLabel(['name' => '/', 'files' => [], 'children' => ['a' => ['name' => 'a'], 'b' => ['name' => 'b']]]) === null);
assert(PackageSections::folderLabel(null) === null);

assert(PackageSections::formatBytes(512) === '512 B');
assert(PackageSections::formatBytes(1101803) === '1.1 MB');
assert(PackageSections::formatBytes(383942146) === '384 MB');
assert(PackageSections::formatBytes(28800000000) === '29 GB');
assert(PackageSections::formatBytes(2880000000) === '2.9 GB');

echo "PackageSectionsTest OK\n";
