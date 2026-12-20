<?php
declare(strict_types=1);

use OmekaDipViewer\Media\Renderer\DipPackage;

require dirname(__DIR__) . '/vendor/autoload.php';

// A package's credit line comes from its media's dcterms:contributor values (item 28358's Flickr package).
assert(DipPackage::creditLine(['PlayStation.Blog (Flickr: playstationblog)']) === 'PlayStation.Blog (Flickr: playstationblog)');
assert(DipPackage::creditLine(['  A  ', 'B', 'A']) === 'A; B');
assert(DipPackage::creditLine(["Line\none"]) === 'Line one');
assert(DipPackage::creditLine([]) === null);
assert(DipPackage::creditLine(['', '  ']) === null);

echo "PackageCreditTest OK\n";
