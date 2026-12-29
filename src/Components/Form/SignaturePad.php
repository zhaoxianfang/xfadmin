<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Form;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 手写签名板（Pointer Events 原生实现，支持鼠标 / 触屏 / 触控笔）
 *
 * 常用于合同签署、审批确认等场景：签名后自动把 PNG dataURL 写入隐藏字段，
 * 随表单一起提交；支持「撤销」与「清空」，每次变更派发 `xf:signature-change`
 * 事件（detail: {name, empty, dataUrl}）。
 *
 * XfAdmin::signaturePad([
 *     'name' => 'signature',      // 隐藏字段名（留空则不输出隐藏字段）
 *     'value' => '',              // 初始签名 dataURL（编辑已有签名时回填）
 *     'width' => 480,             // 画布宽度（像素）
 *     'height' => 180,            // 画布高度（像素）
 *     'color' => '#1e293b',       // 笔迹颜色（十六进制）
 *     'line_width' => 2,          // 笔迹粗细
 *     'hint' => '请在上方区域手写签名',
 * ])
 */
class SignaturePad extends Component
{
    protected function defaults(): array
    {
        return [
            'name' => '',
            'value' => '',
            'width' => 480,
            'height' => 180,
            'color' => '#1e293b',
            'line_width' => 2,
            'hint' => '请在上方区域手写签名',
        ];
    }

    protected function html(): string
    {
        $width = max(160, min(1200, $this->intOpt('width', 480)));
        $height = max(80, min(600, $this->intOpt('height', 180)));
        $lineWidth = max(1, min(20, $this->intOpt('line_width', 2)));
        $color = $this->hexColor($this->get('color'), '#1e293b');
        $name = $this->stringOpt('name');
        $value = $this->scalarOpt('value');
        $hint = $this->scalarOpt('hint');

        $canvasId = $this->resolveId('xf-signature');
        $hidden = $name !== ''
            ? '<input type="hidden" name="'.$this->escape($name).'" value="'.$this->escape($value).'" data-xf-signature-input>'
            : '';

        return '<div'.$this->attrs(array_merge([
            'class' => 'xf-signature',
        ], $this->initAttrs('signaturePad', [
            'color' => $color,
            'lineWidth' => $lineWidth,
            'width' => $width,
            'height' => $height,
            'name' => $name,
            'value' => $value,
        ]))).'>'
            .'<canvas id="'.$this->escape($canvasId).'" class="xf-signature-canvas"'
            .' width="'.$width.'" height="'.$height.'"'
            .' style="width:'.$width.'px;height:'.$height.'px;"'
            .' role="img" aria-label="手写签名区域" data-xf-signature-canvas></canvas>'
            .$hidden
            .'<div class="xf-signature-tools d-flex justify-content-between align-items-center mt-2 gap-2 flex-wrap">'
            .($hint !== '' ? '<small class="text-muted">'.$this->escape($hint).'</small>' : '<span></span>')
            .'<div class="d-flex gap-2">'
            .'<button type="button" class="btn btn-sm btn-soft-secondary" data-xf-signature-undo>'
            .'<i class="ti ti-arrow-back-up me-1" aria-hidden="true"></i>撤销</button>'
            .'<button type="button" class="btn btn-sm btn-soft-danger" data-xf-signature-clear>'
            .'<i class="ti ti-trash me-1" aria-hidden="true"></i>清空</button>'
            .'</div></div></div>';
    }

    /** 只接受十六进制颜色，防止注入 Canvas 绘图上下文 */
    private function hexColor(mixed $value, string $default): string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';

        return preg_match('/^#[0-9a-fA-F]{3,8}$/', $text) === 1 ? $text : $default;
    }
}
