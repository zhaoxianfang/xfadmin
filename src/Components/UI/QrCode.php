<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;

/**
 * 二维码卡片（依赖包内 qrcode-generator 插件，按需加载）
 *
 * 把一段文本或网址渲染为 SVG 二维码，支持纠错等级、前景/背景色、说明文字
 * 与下载按钮；生成完成后派发 `xf:qr-ready` 事件（detail: {value, dataUrl}）。
 *
 * XfAdmin::qrCode([
 *     'value' => 'https://example.com/order/1001',
 *     'size' => 160,           // 显示边长（像素，80~480）
 *     'ec' => 'M',             // 纠错等级：L|M|Q|H
 *     'fg' => '#111827',       // 前景色（十六进制）
 *     'bg' => '#ffffff',       // 背景色（十六进制）
 *     'label' => '扫码查看详情',
 *     'download' => true,      // 是否显示下载按钮
 * ])
 */
class QrCode extends Component
{
    protected function defaults(): array
    {
        return [
            'value' => '',
            'size' => 160,
            'ec' => 'M',
            'fg' => '#111827',
            'bg' => '#ffffff',
            'label' => '',
            'download' => false,
        ];
    }

    /** qrcode 插件按需加载 */
    public function assets(): array
    {
        return ['qrcode'];
    }

    protected function html(): string
    {
        $value = $this->scalarOpt('value');
        $size = max(80, min(480, $this->intOpt('size', 160)));
        $ec = $this->enum($this->get('ec'), ['L', 'M', 'Q', 'H'], 'M');
        $fg = $this->hexColor($this->get('fg'), '#111827');
        $bg = $this->hexColor($this->get('bg'), '#ffffff');
        $label = $this->scalarOpt('label');

        $body = '<div class="xf-qr-canvas" data-xf-qr-body style="width:'.$size.'px;height:'.$size.'px;">'
            .'<span class="text-muted small">二维码生成中…</span></div>';
        $labelHtml = $label !== '' ? '<div class="xf-qr-label">'.$this->escape($label).'</div>' : '';
        $downloadHtml = $this->get('download')
            ? '<button type="button" class="btn btn-sm btn-soft-secondary mt-2" data-xf-qr-download>'
                .'<i class="ti ti-download me-1" aria-hidden="true"></i>下载二维码</button>'
            : '';

        return '<div'.$this->attrs(array_merge([
            'class' => 'xf-qr-card',
        ], $this->initAttrs('qrCode', [
            'value' => $value,
            'size' => $size,
            'ec' => $ec,
            'fg' => $fg,
            'bg' => $bg,
        ]))).'>'
            .$body.$labelHtml.$downloadHtml
            .'</div>';
    }

    /** 只接受十六进制颜色，防止注入 SVG 属性 */
    private function hexColor(mixed $value, string $default): string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';

        return preg_match('/^#[0-9a-fA-F]{3,8}$/', $text) === 1 ? $text : $default;
    }
}
