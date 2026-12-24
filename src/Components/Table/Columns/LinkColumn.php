<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use zxf\XfAdmin\Components\Table\Column;
use zxf\XfAdmin\Components\Table\Columns\Concerns\CellFormatting;
use zxf\XfAdmin\Support\Html;

/**
 * 链接列（把单元格值渲染为可点击 URL）
 *
 *   LinkColumn::make('url')->text('打开')->external()                  // 直接以字段值为地址
 *   LinkColumn::make('id')->url('/admin/users/{id}')->text('查看详情')   // 用模板拼地址
 *   LinkColumn::make('domain')->textField('site_name')->icon('ti ti-world')
 *
 * 安全：href 一律经协议白名单校验（仅放行 http(s)/mailto/tel/相对路径），
 * 字段值来自数据库时也不会形成 javascript: 伪协议的 XSS 汇点。
 */
class LinkColumn extends Column
{
    use CellFormatting;

    /**
     * 列默认配置
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return parent::defaults() + [
            'url' => null,        // 地址模板（支持 {field} 占位）；null = 直接用字段值
            'text' => null,      // 链接文案（固定文本，优先于 text_field）
            'text_field' => null,      // 文案取自哪个字段（默认本列字段）
            'icon' => null,      // 前置图标（ti ti-xxx）
            'external' => false,    // 新窗口打开（自动补 rel=noopener）
            'target' => null,      // 显式 target
            'title' => null,      // 悬浮提示（支持 {field}）
            'fallback' => '-',      // 地址为空时的占位
        ];
    }

    /**
     * 输出列配置
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        $config = parent::toArray();
        $field = $this->name;
        $config['cell'] = function (mixed $row) use ($field): string {
            return $this->renderLink($row, $field);
        };

        return $config;
    }

    /**
     * 渲染链接
     *
     * @param  mixed  $row  整行数据
     * @param  string  $field  字段名
     * @return string result
     */
    protected function renderLink(mixed $row, string $field): string
    {
        $rawUrl = $this->getOption('url');
        $url = is_string($rawUrl) && $rawUrl !== ''
            ? $this->safeUrl($this->tpl($rawUrl, $row))
            : $this->safeUrl(Column::valueOf($row, $field));
        $textField = $this->getOption('text_field');
        $text = $this->getOption('text');
        if ($text === null) {
            $text = is_string($textField) && $textField !== ''
                ? $this->textOf(Column::valueOf($row, $textField))
                : $this->textOf(Column::valueOf($row, $field));
        }
        $fallback = (string) $this->getOption('fallback');
        if ($text === '' && $url === '#') {
            return '<span class="text-muted">'.Html::escape($fallback).'</span>';
        }
        $target = $this->getOption('target');
        if ($target === null) {
            $target = $this->getOption('external') ? '_blank' : null;
        }
        $attrs = [
            'href' => $url,
            'class' => 'xf-cell-link text-decoration-none',
        ];
        if (is_string($target) && $target !== '') {
            $attrs['target'] = $target;
            // 新窗口打开时必须断开 opener 引用，防反向 window.opener 劫持
            if ($target === '_blank') {
                $attrs['rel'] = 'noopener noreferrer';
            }
        }
        $title = $this->getOption('title');
        if (is_string($title) && $title !== '') {
            $attrs['title'] = $this->tpl($title, $row);
        }
        $icon = $this->getOption('icon');
        $iconHtml = is_string($icon) && $icon !== ''
            ? '<i class="'.Html::escape($icon).' me-1" aria-hidden="true"></i>'
            : '';

        return '<a'.Html::attrs($attrs).'>'.$iconHtml.Html::escape($text !== '' ? $text : $url).'</a>';
    }
}
