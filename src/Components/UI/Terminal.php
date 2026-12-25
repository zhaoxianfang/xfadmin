<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 终端窗口（把命令行记录渲染成 macOS/Linux 终端外观，用于文档的安装步骤、部署日志）
 *
 * 纯 CSS 实现：不依赖 xterm.js 之类的重型终端库，只是「长得像终端」的静态代码块。
 * 每一行按类型着色（命令 / 输出 / 错误 / 提示），并保留换行与空格。
 *
 * XfAdmin::terminal([
 *     'title' => 'bash — 安装依赖',       // 标题栏文字（默认 bash）
 *     'lines' => [
 *         ['text' => 'composer require zxf/xfadmin', 'type' => 'cmd', 'prompt' => '$'],
 *         ['text' => 'Info from https://repo.packagist.org', 'type' => 'info'],
 *         ['text' => 'Package installed successfully.', 'type' => 'success'],
 *         ['text' => 'Permission denied: ./storage', 'type' => 'error'],
 *     ],
 *     'prompt'  => '$',       // 默认提示符
 *     'copy'    => true,      // 右上角「复制全部」按钮（navigator.clipboard，无插件依赖）
 *     'max_height' => '320px', // 内容区最大高度，超出滚动
 * ])
 */
class Terminal extends Component
{
    /** 行类型白名单：非法值回退 output，防止任意 class 注入 */
    private const LINE_TYPES = ['cmd', 'output', 'info', 'success', 'error', 'warn', 'comment'];

    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'title' => 'bash',
            'lines' => [],
            'prompt' => '$',
            'copy' => true,
            'max_height' => null,
            // 标题栏左侧的三个小圆点（纯装饰，可用 false 关闭）
            'traffic_lights' => true,
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $lines = $lineList = $this->arrayOpt('lines');
        $prompt = $this->stringOpt('prompt', '$');
        $copy = (bool) $this->get('copy');

        // 复制内容在服务端拼好，挂到根元素的 data 上；JS 只读取、不重新拼装（避免前后端两份逻辑）
        $plain = [];
        foreach ($lines as $line) {
            if (is_string($line)) {
                $plain[] = $line;
                continue;
            }
            if (is_array($line)) {
                $plain[] = (string) ($line['text'] ?? '');
            }
        }
        $plainText = implode("\n", $plain);

        $maxHeight = $this->cssLen($this->get('max_height'));

        $attrs = ['class' => 'xf-terminal'];
        if ($copy && $plainText !== '') {
            $attrs = array_merge($attrs, $this->initAttrs('terminal', ['text' => $plainText]));
        }

        $html = '<div'.$this->attrs($attrs).'>';

        // 标题栏
        $html .= '<div class="xf-terminal-bar">';
        if ($this->get('traffic_lights')) {
            $html .= '<span class="xf-terminal-lights" aria-hidden="true">'
                .'<i class="xf-terminal-light is-close"></i>'
                .'<i class="xf-terminal-light is-min"></i>'
                .'<i class="xf-terminal-light is-max"></i>'
                .'</span>';
        }
        $html .= '<span class="xf-terminal-title">'.$this->escape($this->stringOpt('title', 'bash')).'</span>';
        if ($copy && $plainText !== '') {
            $html .= '<button type="button" class="xf-terminal-copy" data-xf-terminal-copy'
                .' aria-label="复制终端全部内容"><i class="ti ti-copy"></i></button>';
        }
        $html .= '</div>';

        // 内容区
        $bodyStyle = $maxHeight !== '' ? ' style="max-height:'.$maxHeight.'"' : '';
        $html .= '<div class="xf-terminal-body"'.$bodyStyle.'>';

        if ($lines === []) {
            $html .= '<div class="xf-terminal-line is-comment">（暂无输出）</div>';
        }

        foreach ($lines as $line) {
            // 允许纯字符串行：默认当作命令行的输出
            if (is_string($line)) {
                $line = ['text' => $line];
            }
            if (! is_array($line)) {
                continue;
            }

            $type = $this->enum($line['type'] ?? 'output', self::LINE_TYPES, 'output');
            $text = (string) ($line['text'] ?? '');
            $linePrompt = $this->scalarText($line['prompt'] ?? ($type === 'cmd' ? $prompt : ''));

            $html .= '<div class="xf-terminal-line is-'.$type.'">';
            if ($linePrompt !== '') {
                $html .= '<span class="xf-terminal-prompt">'.$this->escape($linePrompt).'</span>';
            }
            // 命令行的文本原样输出前先转义，再保留原始空格（white-space:pre-wrap 由 CSS 负责）
            $html .= '<span class="xf-terminal-text">'.$this->escape($text).'</span>';
            $html .= '</div>';
        }

        $html .= '</div></div>';

        return $html;
    }
}
