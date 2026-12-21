<?php
declare(strict_types=1);

use PrestaShopCloudPrint\Languages;
use PrestaShopCloudPrint\Store;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

require_once _PS_MODULE_DIR_ . 'cloudprint/controllers/admin/AdminCloudPrintController.php';
require_once _PS_MODULE_DIR_ . 'cloudprint/controllers/front/finish.php';

function screen(array $query, array $post = []): string
{
    $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
    $_GET = $query;
    $_POST = $post;
    $controller = new AdminCloudPrintController();
    $controller->initContent();

    return (string) Context::getContext()->smarty->getTemplateVars('content');
}

$id = (int) demoOrder('CPNEW')->id;
$html = screen(['shop_id' => '1']);
check(str_contains($html, 'cpps-layout') && str_contains($html, 'value="connect"'), 'Settings form');
check(preg_match('~value="connect"(.*?)</form>~s', $html, $login)
    && str_contains($login[1], $labels['login']) && !str_contains($login[1], '<select'), 'Sign-in must use server settings');
$html = screen(['order_id' => (string) $id]);
check(str_contains($html, '<iframe') && str_contains($html, 'cpps-document'), 'PDF preview page');
$unlinked = $printing->preview(demoOrder('CPNEW'), 'packing', []);
$csrf = $module->formToken();
check(str_contains($module->hookDisplayAdminOrderSide(['id_order' => $id]), 'cp-order-card'), 'Order card');
try {
    screen([], ['cp_op' => 'disconnect', 'cp_csrf' => 'invalid']);
    throw new RuntimeException('Invalid CSRF token allowed');
} catch (AccessDeniedHttpException) {
}
$html = screen([], ['cp_csrf' => $csrf, 'cp_op' => 'batch', 'orders' => [$id]]);
check(str_contains($html, $labels['connectPrinter']), 'Batch without account');
$html = screen([], [
    'cp_csrf' => $csrf, 'cp_op' => 'printer', 'printer' => Api::FIRST,
    'connection_version' => PrestaShopCloudPrint\Settings::connectionVersion(1, []),
]);
check(str_contains($html, 'role="alert"'), 'Settings error');
$html = screen(['order_id' => (string) $id, 'document' => 'invoice-999999']);
check(str_contains($html, $labels['missingDocument']), 'Unavailable invoice');
Store::set(1, 'connection', Api::connection());
$html = screen(['order_id' => (string) $id, 'file' => $unlinked['token']]);
check(str_contains($html, $labels['previewExpired']), 'Previous account PDF accessible');
$html = screen(['shop_id' => '1', 'resume' => (string) $id]);
check(str_contains($html, $labels['network']) && str_contains($html, 'value="disconnect"'), 'Offline settings');
$html = screen(['order_id' => (string) $id], ['cp_csrf' => $csrf, 'cp_op' => 'send', 'preview' => 'expired']);
check(str_contains($html, $labels['previewExpired']), 'Expired preview');

$definition = new class {
    public function __construct(public $actions = new PrestaShop\PrestaShop\Core\Grid\Action\Bulk\BulkActionCollection())
    {
    }

    public function getBulkActions()
    {
        return $this->actions;
    }
};
$module->hookActionOrderGridDefinitionModifier(['definition' => $definition]);
$action = $definition->actions->toArray()[0];
check($action['id'] === 'cloudprint' && $action['options']['attributes']['data-csrf'] === $csrf, 'Grid action');
$_GET = ['controller' => 'AdminOrders'];
$_POST = [];
$c->controller = new AdminCloudPrintController();
$module->hookDisplayBackOfficeHeader();
check((bool) preg_grep('~views/assets/orders.js~', $c->controller->js_files), 'Grid JavaScript');

function renderAdmin(array $p): string
{
    $ui = 'en';
    $l = Languages::labels($ui);
    $e = [PrestaShopCloudPrint\Documents::class, 'text'];
    $url = static fn (array $query = []) => '/admin/?' . http_build_query($query);
    $assets = '/modules/cloudprint/views/assets/';
    $csrf = 'demo';
    ob_start();
    require _PS_MODULE_DIR_ . 'cloudprint/views/templates/admin/screen.php';

    return ob_get_clean();
}

$devices = $client->printers(Api::connection()['link']);
$view = $settings->page(1) + ['query' => ['shop_id' => 1], 'shops' => [1 => 'Shop'], 'testKey' => ''];
$view['printers'] = $devices;
$html = renderAdmin($view);
check(str_contains($html, 'https://cloudprint.me/download-agent') && str_contains($html, $labels['switchAccount']), 'Connected account actions');
check(str_contains($html, 'value="test"') && str_contains($html, '&lt;Device&gt;'), 'Printer list or escaping');
check(!str_contains($html, '<Device>') && !str_contains($html, Api::connection()['link']['secret']), 'Unescaped device or exposed credential');
$sample = demoOrder('CPNEW');
$row = $printing->preview($sample, 'packing', Api::connection());
$actions = [
    'order' => $id, 'docs' => ['packing' => $labels['slip']], 'document' => 'packing',
    'printers' => $devices, 'orderUrl' => '/order', 'settingsUrl' => '/settings',
    'autoJob' => $printing->automaticJob($sample, Api::connection()['link']), 'edit' => true, 'connected' => true,
];
$html = renderAdmin($row + $actions);
check(str_contains($html, 'value="auto_retry"') && !str_contains($html, 'value="send"'), 'Duplicate automatic retry actions');
$sample = demoOrder('CPDOCS');
$state = (int) Configuration::get('PS_OS_SHIPPING');
Store::set(1, 'auto_status', $state);
$api->fault = 'lost';
fails('network', fn () => $jobs->automatic($sample, $state));
$api->fault = '';
$actions['autoJob'] = $printing->automaticJob($sample, Api::connection()['link']);
$actions['order'] = (int) $sample->id;
$actions['docs'] = PrestaShopCloudPrint\Documents::list($sample, $labels);
$actions['document'] = array_keys($actions['docs'])[1];
$row = $printing->preview($sample, $actions['document'], Api::connection());
$html = renderAdmin($row + $actions);
check(str_contains($html, 'value="auto_retry"') && str_contains($html, 'value="send"'), 'Separate print actions');
check(str_contains($html, 'value="' . $row['token'] . '"'), 'Wrong form preview');
