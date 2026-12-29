<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;

/**
 * 可展开文本（长文本默认按行数折叠，超出时自动出现「展开/收起」按钮）
 *
 * 常用于表格详情、日志与商品描述；仅在内容真实溢出时显示切换按钮，
 * 展开状态变化时派发 `xf:expandable-toggle`（detail: {expanded, el}）。
 *
 * XfAdmin::expandableText([
 *     'text'     => '很长的说明文字…',  // 纯文本（自动转义）
 *     'lines'    => 3,                // 收起时显示行数（1~12）
 *     'more'     => '展开',
 *     'less'     => '收起',
 *     'expanded' => false,            // 初始是否展开
 *     'html'     => false,            // true 时 text 按可信 HTML 输出
 * ])
 */
class ExpandableText extends Component
{
    protected function defaults(): array
    {
        return [
            'text' => '',
            'lines' => 3,
            'more' => '展开',
            'less' => '收起',
            'expanded' => false,
            'html' => false,
        ];
    }

    protected function html(): string
    {
        $lines = max(1, min(12, $this->intOpt('lines', 3)));
        $expanded = (bool) $this->get('expanded');
        $text = $this->get('html') ? $this->raw($this->get('text')) : $this->escape($this->get('text'));
        $more = $this->scalarOpt('more', '展开');
        $less = $this->scalarOpt('less', '收起');
        $contentId = $this->resolveId('xf-expand');

        return '<div'.$this->attrs(array_merge([
            'class' => 'xf-expandable'.($expanded ? ' is-expanded' : ''),
        ], $this->initAttrs('expandableText', [
            'lines' => $lines,
            'more' => $more,
            'less' => $less,
            'expanded' => $expanded,
        ]))).'>'
            .'<div class="xf-expandable-body" id="'.$this->escape($contentId).'"'
            .' style="-webkit-line-clamp:'.$lines.';">'.$text.'</div>'
            .'<button type="button" class="btn btn-link btn-sm p-0 xf-expandable-toggle d-none"'
            .' aria-expanded="'.($expanded ? 'true' : 'false').'"'
            .' aria-controls="'.$this->escape($contentId).'">'
            .'<span class="xf-expandable-label">'.($expanded ? $this->escape($less) : $this->escape($more)).'</span>'
            .' <i class="ti '.($expanded ? 'ti-chevron-up' : 'ti-chevron-down').' xf-expandable-icon" aria-hidden="true"></i>'
            .'</button></div>';
    }
}
