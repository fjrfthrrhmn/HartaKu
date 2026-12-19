<?php

function appUrl(string $path): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $pos = strpos($script, '/src/');
    $base = $pos === false ? '' : substr($script, 0, $pos);

    return $base . '/' . ltrim($path, '/');
}
