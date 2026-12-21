<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

use Configuration;
use Db;
use Feature;
use Image;
use Language;
use Order;
use PDFGenerator;
use StockAvailable;

final class PackingSlip
{
    private readonly array $labels;
    private readonly int $shop;

    public function __construct(
        private readonly Order $order,
        private readonly string $language,
        private readonly array $layout
    ) {
        $this->shop = (int) $order->id_shop;
        $this->labels = Languages::labels($language);
    }

    public static function page(string $title, string $body, string $language): string
    {
        $pdf = new PDFGenerator();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setMargins(15, 16, 15);
        $pdf->setAutoPageBreak(true, 16);
        // PrestaShop's fallback Helvetica lacks Cyrillic and several European characters.
        $pdf->setFontForLang(isset($pdf->font_by_lang[$language]) ? $language : 'en');
        $pdf->setRTL($language === 'ar');
        $pdf->setTitle($title);
        $pdf->AddPage();
        $pdf->writeHTML('<h1 style="color:#20394a">' . Documents::text($title) . '</h1>' . $body);

        return $pdf->Output('', 'S');
    }

    public function render(): string
    {
        $number = $this->order->id . ' · ' . $this->order->reference;
        $title = str_replace('{number}', $number, $this->labels['orderNumber']);
        $photos = $this->enabled('productPhoto');
        $width = $photos ? '50%' : '62%';
        $body = '<p>' . Documents::text($title) . '</p><table cellpadding="6">'
            . '<thead><tr style="background-color:#e5f0f5">' . ($photos ? '<th width="12%"></th>' : '')
            . '<th width="' . $width . '">' . Documents::text($this->labels['item']) . '</th>'
            . '<th width="23%">' . Documents::text($this->labels['sku']) . '</th>'
            . '<th width="15%">' . Documents::text($this->labels['qty']) . '</th></tr></thead>';
        foreach ($this->order->getProductsDetail() as $line) {
            $product = (int) $line['product_id'];
            $variant = (int) $line['product_attribute_id'];
            $body .= '<tr nobr="true">'
                . ($photos ? '<td width="12%">' . $this->photo($product, $variant) . '</td>' : '')
                . '<td width="' . $width . '">' . Documents::text($line['product_name'])
                . $this->details($product, $variant) . '</td>'
                . '<td width="23%">' . $this->value($line['product_reference'] ?: '—') . '</td>'
                . '<td width="15%">' . (int) $line['product_quantity'] . '</td></tr>';
        }
        $body .= '</table>' . ($this->enabled('customerNote') ? $this->customerNotes() : '');

        return self::page($this->labels['slip'], $body, $this->language);
    }

    private function enabled(string $field): bool
    {
        return in_array($field, $this->layout['fields'] ?? [], true);
    }

    private function value(string $value): string
    {
        $escaped = Documents::text($value);
        if ($this->language === 'ar' && !preg_match('/[\p{Arabic}\p{Hebrew}]/u', $value)) {
            return '<span dir="ltr">' . $escaped . '</span>';
        }

        return $escaped;
    }

    private function photo(int $product, int $variant): string
    {
        $prefix = _DB_PREFIX_;
        $image = $variant ? Db::getInstance()->getValue(
            "SELECT i.id_image FROM {$prefix}product_attribute_image p
             JOIN {$prefix}image_shop i ON i.id_image=p.id_image
             WHERE p.id_product_attribute=$variant AND i.id_product=$product AND i.id_shop=$this->shop
             ORDER BY i.id_image"
        ) : null;
        $image = (int) ($image ?: (Image::getCover($product, $this->shop)['id_image'] ?? 0));
        if (!$image) {
            return '';
        }
        $base = _PS_PRODUCT_IMG_DIR_ . Image::getImgFolderStatic($image) . $image;
        $path = is_file($base . '-small_default.jpg') ? $base . '-small_default.jpg' : $base . '.jpg';

        return is_file($path) ? '<img width="34" src="' . Documents::text($path) . '" />' : '';
    }

    private function details(int $product, int $variant): string
    {
        $details = '';
        if ($this->enabled('location')) {
            $location = StockAvailable::getLocation($product, $variant, $this->shop);
            if (is_string($location) && $location !== '') {
                $details .= '<br/><small>' . Documents::text($this->labels['location'])
                    . ' · ' . $this->value($location) . '</small>';
            }
        }
        if ($this->enabled('productFields') && Feature::isFeatureActive()) {
            foreach ($this->features($product) as $feature) {
                if (isset($this->layout['features']) && !in_array((int) $feature['id_feature'], $this->layout['features'], true)) {
                    continue;
                }
                $details .= '<br/><small>' . $this->value($feature['name'] . ' · ' . $feature['value']) . '</small>';
            }
        }

        return $details;
    }

    private function features(int $product): array
    {
        // Product::getFrontFeaturesStatic caches by product and language only, even in a mixed-shop batch.
        $prefix = _DB_PREFIX_;
        $lang = (int) (Language::getIdByIso($this->language) ?: $this->order->id_lang);
        $sort = Configuration::get('PS_FEATURE_VALUES_ORDER') === 'name' ? 'vl.value' : 'v.position';

        return Db::getInstance()->executeS(
            "SELECT f.id_feature, l.name, vl.value FROM {$prefix}feature_product p
             JOIN {$prefix}feature f ON f.id_feature=p.id_feature
             JOIN {$prefix}feature_shop s ON s.id_feature=f.id_feature AND s.id_shop=$this->shop
             JOIN {$prefix}feature_lang l ON l.id_feature=f.id_feature AND l.id_lang=$lang
             JOIN {$prefix}feature_value v ON v.id_feature_value=p.id_feature_value
             JOIN {$prefix}feature_value_lang vl ON vl.id_feature_value=v.id_feature_value AND vl.id_lang=$lang
             WHERE p.id_product=$product ORDER BY f.position, $sort"
        );
    }

    private function customerNotes(): string
    {
        $notes = Db::getInstance()->executeS(
            'SELECT message FROM ' . _DB_PREFIX_ . 'message WHERE private=0 AND id_employee=0 AND id_customer='
            . (int) $this->order->id_customer . ' AND id_order=' . (int) $this->order->id . ' ORDER BY id_message'
        );
        $body = '';
        foreach ($notes as $note) {
            $body .= '<p><b>' . Documents::text($this->labels['customerNote']) . '</b><br/>'
                . $this->value(strip_tags($note['message'])) . '</p>';
        }

        return $body;
    }
}
