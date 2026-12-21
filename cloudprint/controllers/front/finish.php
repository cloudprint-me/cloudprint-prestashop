<?php
declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

class CloudprintFinishModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        echo '<!doctype html><meta charset="utf-8"><title>CloudPrint · PrestaShop</title><p>CloudPrint · PrestaShop</p><script>const next=sessionStorage.getItem("cpps-return");if(next && new URL(next,location.origin).origin===location.origin){sessionStorage.removeItem("cpps-return");location.replace(next)}</script>';
        exit;
    }
}
