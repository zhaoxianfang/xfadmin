<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * JSON 树形查看器（把数组/对象渲染成可折叠的层级结构，零 JS 零插件）
 *
 * 调试接口返回值、查看配置快照时，直接把 JSON 丢进 CodeBlock 会是一大坨
 * 无法折叠的纯文本；本组件用原生 <details>/<summary> 做折叠，浏览器自带展开交互。
 *
 * XfAdmin::jsonViewer([
 *     'data'   => ['code' => 0, 'data' => ['id' => 12, 'tags' => ['a', 'b']]],
 *     'expand' => 2,        // 展开到第几层（0 = 全部折叠，null = 全部展开）
 *     'max_depth' => 8,     // 超过该层只显示 "…"（防止超大对象把页面撑爆）
 *     'key_label' => '键',   // 「键数量」提示文案
 *     'empty'  => '（空）',  // 空数组/空对象的显示占位
 * ])
 */
class JsonViewer extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'data' => [],
            'expand' => 2,          // 展开层数；null = 全部展开
            'max_depth' => 8,
            'empty' => '（空）',
            'label' => '',          // 顶部标题（如「GET /api/users 响应」）
            'items_count' => false,  // 是否在折叠标题里显示子项数量
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $data = $this->get('data');
        $maxDepth = max(1, min(32, $this->intOpt('max_depth', 8)));
        $expand = $this->get('expand');
        // null 表示「全部展开」；其余值走 intOpt 安全转换（误传数组/对象时回退默认层数，
        // 不会因为 (int) 强转 stdClass 触发 "Object could not be converted to int" 告警）
        $expandDepth = $expand === null ? $maxDepth : max(0, min($maxDepth, $this->intOpt('expand', 2)));

        $body = $this->renderValue($data, 0, $maxDepth, $expandDepth);

        $html = '<div'.$this->attrs(['class' => 'xf-json']).'>';
        if ($this->stringOpt('label') !== '') {
            $html .= '<div class="xf-json-head"><i class="ti ti-braces me-1"></i>'
                .$this->escape($this->stringOpt('label')).'</div>';
        }
        $html .= '<div class="xf-json-body">'.$body.'</div>';

        return $html.'</div>';
    }

    /**
     * 递归渲染一个值：容器展开成 <details>，标量渲染成一行「键: 值」
     *
     * @param  mixed  $value  当前值
     * @param  int  $level  当前层级（从 0 开始）
     * @param  int  $maxDepth  最大渲染层级
     * @param  int  $expandDepth  默认展开到第几层
     * @param  string  $key  当前值对应的键名（列表项为空）
     * @return string 渲染后的 HTML 片段
     */
    private function renderValue(mixed $value, int $level, int $maxDepth, int $expandDepth, string $key = ''): string
    {
        // 标量：直接一行 key: value（按类型着色，便于一眼区分字符串/数字/布尔/null）
        if (! is_array($value)) {
            return $this->renderScalar($key, $value);
        }

        $count = count($value);
        $isList = array_is_list($value);

        if ($count === 0) {
            return '<div class="xf-json-row">'
                .$this->renderKey($key, $isList)
                .'<span class="xf-json-empty">'.$this->escape($this->stringOpt('empty', '（空）')).'</span></div>';
        }

        // 超出最大层级：只提示还有多少子项，不再递归，避免深层/循环引用把页面撑爆
        if ($level >= $maxDepth) {
            return '<div class="xf-json-row">'
                .$this->renderKey($key, $isList)
                .'<span class="xf-json-more">…（'.$count.' 项已省略）</span></div>';
        }

        $open = $level < $expandDepth ? ' open' : '';
        $brackets = $isList ? ['[', ']'] : ['{', '}'];
        $summaryText = ($isList ? '数组' : '对象')
            .($this->get('items_count') ? ' '.$count.' 项' : '');

        $html = '<details class="xf-json-node"'.$open.'>';
        $html .= '<summary class="xf-json-summary">'
            .$this->renderKey($key, $isList)
            .'<span class="xf-json-meta">'.$this->escape($brackets[0].' '.$summaryText.' '.$brackets[1]).'</span>'
            .'</summary>';
        $html .= '<div class="xf-json-children">';

        foreach ($value as $childKey => $childValue) {
            $html .= $this->renderValue(
                $childValue,
                $level + 1,
                $maxDepth,
                $expandDepth,
                $isList ? '' : (string) $childKey
            );
        }

        return $html.'</div></details>';
    }

    /**
     * 渲染标量行
     *
     * @param  string  $key  键名
     * @param  mixed  $value  值
     * @return string HTML
     */
    private function renderScalar(string $key, mixed $value): string
    {
        if (is_bool($value)) {
            $type = 'bool';
            $text = $value ? 'true' : 'false';
        } elseif ($value === null) {
            $type = 'null';
            $text = 'null';
        } elseif (is_int($value) || is_float($value)) {
            $type = 'number';
            $text = is_float($value) ? rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.') : (string) $value;
        } elseif (is_string($value)) {
            $type = 'string';
            // 字符串加引号，与数字/布尔区分（同时让空串可见）
            $text = '"'.$value.'"';
        } else {
            // 不可字符串化对象（如闭包/stdClass 泄漏进来）：序列化兜底，避免触发 PHP 致命错误
            $type = 'other';
            $text = (string) json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return '<div class="xf-json-row">'
            .$this->renderKey($key, $key === '')
            .'<span class="xf-json-value xf-json-'.$type.'">'.$this->escape($text).'</span>'
            .'</div>';
    }

    /**
     * 渲染键名（列表项没有名字时输出序号占位，保持每行首列对齐）
     *
     * @param  string  $key  键名
     * @param  bool  $isIndex  是否为列表项
     * @return string HTML
     */
    private function renderKey(string $key, bool $isIndex): string
    {
        if ($key === '') {
            return $isIndex ? '<span class="xf-json-key xf-json-index">·</span>' : '';
        }

        return '<span class="xf-json-key">'.$this->escape($key).'</span><span class="xf-json-colon">:</span>';
    }
}
