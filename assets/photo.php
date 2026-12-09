<?php
// Product and recipe photos live under assets/img/ (recipes/ and products/); the database keeps the
// path relative to the project, e.g. "assets/img/recipes/PRE-RED-VEL.jpg". This turns it into a
// browser URL with a version stamp, or '' when it is not one of our image files.
if (!function_exists('clPhotoUrl')) {
    function clPhotoUrl(?string $path): string
    {
        $path = trim((string)$path);
        if ($path === '' || !preg_match('#^assets/img/(recipes|products)/[A-Za-z0-9._-]+\.(jpe?g|png|webp)$#', $path)) {
            return '';
        }
        $file = dirname(__DIR__) . '/' . $path;
        return is_file($file) ? '/cl-test/' . $path . '?v=' . filemtime($file) : '';
    }
}
