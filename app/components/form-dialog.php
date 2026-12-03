<?php

function form_dialog_request(): bool
{
    return ($_SERVER['HTTP_X_PUTU_DIALOG'] ?? '') === '1';
}

function form_dialog_redirect(string $location): never
{
    if (form_dialog_request()) {
        header('Cache-Control: no-store');
        header('X-PUTU-Location: ' . $location);
        http_response_code(204);
        exit;
    }

    http_response_code(303);
    redirect($location);
}
