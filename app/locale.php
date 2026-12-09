<?php
function app_lang(): string
{
    return ($_COOKIE["putu-lang"] ?? "") === "en" ? "en" : "id";
}

function tr(string $label): string
{
    if (app_lang() !== "en") return $label;
    static $english;
    $english ??= require __DIR__ . "/../resources/en.php";
    return $english[$label] ?? $label;
}
