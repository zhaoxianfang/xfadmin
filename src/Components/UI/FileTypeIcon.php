<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 文件类型图标（按扩展名自动匹配图标 + 语义色，可带文件名与人类可读的大小）
 *
 * 用于附件列表、导入结果、上传记录等场景：不用为每种类型手工挑图标，
 * 组件内部按扩展名映射到 Tabler 图标与颜色，未知扩展名统一走默认样式。
 *
 * XfAdmin::fileTypeIcon([
 *     'name'    => '第三季度报表.xlsx',   // 文件名（用于推断扩展名）
 *     'size'    => 1048576,             // 字节数（整数按 B/KB/MB 自动换算；也可直接传 '1.2 MB'）
 *     'url'     => '/storage/report.xlsx', // 点击下载地址（可空，仅展示图标）
 *     'show_name' => true,              // 是否显示文件名
 *     'show_size' => true,              // 是否显示大小
 *     'layout'  => 'inline',            // inline（图标+文字一行）| block（图标在上，文字在下）
 *     'size_px' => 32,                  // 图标尺寸（像素）
 *     'remove_url' => null,             // 传入则显示「删除」按钮（如附件已有删除接口时使用）
 * ])
 */
class FileTypeIcon extends Component
{
    /**
     * 扩展名 => [图标 class, 语义色 variant]
     *
     * 只列常用类型；未命中的扩展名回退到 ti-file + secondary，
     * 保证任何文件名都能渲染（不会因为映射表缺失而空白）。
     */
    private const MAP = [
        // 文档
        'pdf' => ['ti-file-type-pdf', 'danger'],
        'doc' => ['ti-file-type-doc', 'info'],
        'docx' => ['ti-file-type-docx', 'info'],
        'xls' => ['ti-file-type-xls', 'success'],
        'xlsx' => ['ti-file-type-xlsx', 'success'],
        'csv' => ['ti-file-type-csv', 'success'],
        'ppt' => ['ti-file-type-ppt', 'warning'],
        'pptx' => ['ti-file-type-ppt', 'warning'],
        'txt' => ['ti-file-text', 'secondary'],
        'md' => ['ti-markdown', 'secondary'],
        'rtf' => ['ti-file-text', 'secondary'],
        // 压缩包
        'zip' => ['ti-file-zip', 'warning'],
        'rar' => ['ti-file-zip', 'warning'],
        '7z' => ['ti-file-zip', 'warning'],
        'gz' => ['ti-file-zip', 'warning'],
        'tar' => ['ti-file-zip', 'warning'],
        // 图片
        'png' => ['ti-photo', 'primary'],
        'jpg' => ['ti-photo', 'primary'],
        'jpeg' => ['ti-photo', 'primary'],
        'gif' => ['ti-photo', 'primary'],
        'webp' => ['ti-photo', 'primary'],
        'svg' => ['ti-vector', 'primary'],
        'ico' => ['ti-photo', 'primary'],
        // 音视频
        'mp3' => ['ti-music', 'purple'],
        'wav' => ['ti-music', 'purple'],
        'flac' => ['ti-music', 'purple'],
        'mp4' => ['ti-movie', 'purple'],
        'mov' => ['ti-movie', 'purple'],
        'avi' => ['ti-movie', 'purple'],
        'mkv' => ['ti-movie', 'purple'],
        // 代码 / 数据
        'php' => ['ti-brand-php', 'purple'],
        'js' => ['ti-brand-javascript', 'warning'],
        'ts' => ['ti-brand-typescript', 'info'],
        'json' => ['ti-braces', 'warning'],
        'xml' => ['ti-code', 'secondary'],
        'html' => ['ti-brand-html5', 'danger'],
        'css' => ['ti-brand-css3', 'info'],
        'sql' => ['ti-database', 'info'],
        'log' => ['ti-file-text', 'secondary'],
        'sh' => ['ti-terminal-2', 'secondary'],
        'yaml' => ['ti-code', 'secondary'],
        'yml' => ['ti-code', 'secondary'],
    ];

    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'name' => '',
            'size' => null,
            'url' => null,
            'show_name' => true,
            'show_size' => true,
            'layout' => 'inline',
            'size_px' => 32,
            'remove_url' => null,
            'ext' => null,   // 直接指定扩展名（不传则从 name 推断）
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $name = $this->stringOpt('name');
        $ext = $this->resolveExt($name);

        [$icon, $variant] = self::MAP[$ext] ?? ['ti-file', 'secondary'];

        $iconPx = max(16, min(96, $this->intOpt('size_px', 32)));
        $layout = $this->get('layout') === 'block' ? 'block' : 'inline';

        $html = '<div'.$this->attrs([
            'class' => Html::cls('xf-file', 'is-'.$layout),
            'style' => '--xf-file-ext:'.$this->escape($ext).';--xf-file-size:'.$iconPx.'px',
        ]).'>';

        $iconHtml = '<span class="xf-file-icon text-'.$variant.'" style="width:'.$iconPx.'px;height:'.$iconPx.'px">'
            .'<i class="'.$this->escape($icon).'" aria-hidden="true"></i>'
            .'<em class="xf-file-ext">'.$this->escape($ext !== '' ? $ext : 'file').'</em>'
            .'</span>';

        // 有下载地址时整块可点击（图标 + 文字都进链接），否则保持纯展示，避免出现点击无反应的假链接
        $url = $this->safeUrl($this->get('url'), '');
        if ($url !== '') {
            $body = $iconHtml.$this->textBlock($name);
            $html .= '<a class="xf-file-link" href="'.$this->escape($url).'"'
                .' title="'.$this->escape($name).'"'
                .($ext === 'pdf' ? ' target="_blank" rel="noopener"' : '').'>'.$body.'</a>';
        } else {
            $html .= '<span class="xf-file-link">'.$iconHtml.$this->textBlock($name).'</span>';
        }

        $removeUrl = $this->safeUrl($this->get('remove_url'), '');
        if ($removeUrl !== '') {
            $html .= '<a class="xf-file-remove" href="'.$this->escape($removeUrl).'"'
                .' aria-label="删除 '.$this->escape($name).'" title="删除">'
                .'<i class="ti ti-x" aria-hidden="true"></i></a>';
        }

        return $html.'</div>';
    }

    /**
     * 文件名 + 大小文字块
     *
     * @param  string  $name  文件名
     * @return string HTML
     */
    private function textBlock(string $name): string
    {
        $showName = (bool) $this->get('show_name');
        $showSize = (bool) $this->get('show_size');
        if (! $showName && ! $showSize) {
            return '';
        }

        $html = '<span class="xf-file-meta">';
        if ($showName && $name !== '') {
            $html .= '<span class="xf-file-name">'.$this->escape($name).'</span>';
        }
        if ($showSize) {
            $size = $this->readableSize($this->get('size'));
            if ($size !== '') {
                $html .= '<span class="xf-file-size">'.$this->escape($size).'</span>';
            }
        }

        return $html.'</span>';
    }

    /**
     * 推断扩展名：显式 ext 优先，其次取文件名最后一个点之后的部分
     *
     * @param  string  $name  文件名
     * @return string 小写扩展名（无扩展名返回空串）
     */
    private function resolveExt(string $name): string
    {
        $explicit = strtolower($this->scalarText($this->get('ext')));
        if ($explicit !== '') {
            return (string) preg_replace('/[^a-z0-9]/', '', $explicit);
        }
        if ($name === '' || ! str_contains($name, '.')) {
            return '';
        }

        $suffix = strtolower(substr($name, (int) strrpos($name, '.') + 1));

        return (string) preg_replace('/[^a-z0-9]/', '', $suffix);
    }

    /**
     * 人类可读的文件大小
     *
     * 支持三种入参：null/'' → 空串（不展示）；纯数字 → 按字节换算；
     * 其它字符串 → 视为调用方已格式化好的文本，原样返回。
     *
     * @param  mixed  $size  字节数或已格式化字符串
     * @return string 形如 '1.2 MB'
     */
    private function readableSize(mixed $size): string
    {
        if ($size === null || $size === '') {
            return '';
        }
        if (! is_numeric($size)) {
            return $this->scalarText($size);
        }

        $bytes = (float) $size;
        if ($bytes < 0) {
            return '';
        }
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = 0;
        // 循环上限由 units 数组长度决定，不会无限循环（$bytes 为 0 时循环不进入）
        while ($bytes >= 1024 && $index < count($units) - 1) {
            $bytes /= 1024;
            $index++;
        }
        // 字节数取整显示，其余保留一位小数并去掉多余的 .0
        $text = $index === 0 ? (string) (int) $bytes : (string) round($bytes, 1);

        return $text.' '.$units[$index];
    }
}
