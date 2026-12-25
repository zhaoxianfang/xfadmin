<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;

/**
 * 敏感信息展示（默认打码，点击「眼睛」显示原文，可一键复制）
 *
 * 用于 API Key / Secret / 手机号 / 身份证等字段：默认只显示掩码，
 * 不给「随手截图就泄露」的机会，同时保留运维人员需要时查看与复制的便利。
 *
 * XfAdmin::secretText([
 *     'value'  => 'sk-live-9f8e7d6c5b4a3210',  // 原文
 *     'mask'   => null,                        // 自定义掩码；null = 全部打码（• × 长度）
 *     'reveal' => false,                       // true = 默认明文显示
 *     'copy'   => true,                        // 是否显示复制按钮
 *     'label'  => 'API Secret',                // 字段名前缀（可选）
 *     'mono'   => true,                        // 等宽字体（密钥/Token 场景建议开启）
 * ])
 *
 * 安全说明：打码只发生在「视觉层」，原文本身就在 HTML 里（服务端渲染的页面本就带它），
 * 因此本组件不是「加密」手段，真正的密钥不要渲染到前端，改用一次性展示 + 后端脱敏接口。
 */
class SecretText extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'value' => '',
            'mask' => null,
            'reveal' => false,
            'copy' => true,
            'label' => '',
            'mono' => true,
            // 保留首尾若干位，中间打码（常见于手机号 / 银行卡号展示）
            'keep_start' => 0,
            'keep_end' => 0,
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $value = $this->scalarOpt('value');
        if ($value === '') {
            return '';
        }

        $masked = $this->masked($value);
        $revealed = (bool) $this->get('reveal');
        $showText = $revealed ? $value : $masked;

        $html = '<span'.$this->attrs([
            'class' => 'xf-secret'.($this->get('mono') ? ' is-mono' : ''),
            // 初始化器：负责「显示/隐藏」切换与复制，原文通过 data 属性传给前端
            ...$this->initAttrs('secret', [
                'masked' => $masked,
                'value' => $value,
                'revealed' => $revealed,
                'copy' => (bool) $this->get('copy'),
            ]),
        ]).'>';

        if ($this->stringOpt('label') !== '') {
            $html .= '<span class="xf-secret-label">'.$this->escape($this->stringOpt('label')).'</span>';
        }

        $html .= '<code class="xf-secret-value" data-xf-secret-value>'.$this->escape($showText).'</code>';

        // 切换按钮：aria-pressed 表达当前状态，读屏能感知「已显示 / 已隐藏」
        $html .= '<button type="button" class="xf-secret-btn" data-xf-secret-toggle'
            .' aria-pressed="'.($revealed ? 'true' : 'false').'"'
            .' aria-label="'.($revealed ? '隐藏内容' : '显示内容').'"'
            .' title="'.($revealed ? '隐藏内容' : '显示内容').'">'
            .'<i class="ti '.($revealed ? 'ti-eye-off' : 'ti-eye').'" aria-hidden="true"></i></button>';

        if ($this->get('copy')) {
            $html .= '<button type="button" class="xf-secret-btn" data-xf-secret-copy'
                .' aria-label="复制内容" title="复制内容">'
                .'<i class="ti ti-copy" aria-hidden="true"></i></button>';
        }

        return $html.'</span>';
    }

    /**
     * 生成掩码文本
     *
     * 优先级：mask 显式传入 > keep_start/keep_end 首尾保留 > 全量打码
     * 使用安全的乘法式重复（str_repeat 次数夹紧），避免超长字符串把内存打爆。
     *
     * @param  string  $value  原文
     * @return string 掩码文本
     */
    private function masked(string $value): string
    {
        $explicit = $this->scalarText($this->get('mask'));
        if ($explicit !== '') {
            return $explicit;
        }

        $length = mb_strlen($value, 'UTF-8');
        $keepStart = max(0, min(32, $this->intOpt('keep_start', 0)));
        $keepEnd = max(0, min(32, $this->intOpt('keep_end', 0)));

        // 首尾保留位数超过总长度时退化为全量打码，防止 substr 越界得到空串
        if ($keepStart + $keepEnd >= $length) {
            return str_repeat('•', max(1, $length));
        }

        if ($keepStart > 0 || $keepEnd > 0) {
            $head = $keepStart > 0 ? mb_substr($value, 0, $keepStart, 'UTF-8') : '';
            $tail = $keepEnd > 0 ? mb_substr($value, $length - $keepEnd, $keepEnd, 'UTF-8') : '';

            return $head.str_repeat('•', $length - $keepStart - $keepEnd).$tail;
        }

        return str_repeat('•', max(1, $length));
    }
}
