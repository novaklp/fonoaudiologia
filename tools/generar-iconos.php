<?php
// Code-native application mark. Run from the project root with PHP GD.
declare(strict_types=1);
foreach ([192, 512] as $size) {
    $image = imagecreatetruecolor($size, $size);
    $blue = imagecolorallocate($image, 37, 99, 235);
    $white = imagecolorallocate($image, 255, 255, 255);
    imagefill($image, 0, 0, $blue);
    $scale = $size / 40;
    imagesetthickness($image, (int) round(3 * $scale));
    foreach ([[11,18,22],[17,12,28],[23,16,24],[29,18,22]] as [$x,$from,$to]) {
        imageline($image, (int) round($x*$scale), (int) round($from*$scale), (int) round($x*$scale), (int) round($to*$scale), $white);
        foreach ([$from,$to] as $y) imagefilledellipse($image, (int) round($x*$scale), (int) round($y*$scale), (int) round(3*$scale), (int) round(3*$scale), $white);
    }
    imagepng($image, __DIR__.'/../public/icons/icon-'.$size.'.png');
    imagedestroy($image);
}
