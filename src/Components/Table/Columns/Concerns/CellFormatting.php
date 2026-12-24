<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns\Concerns;

/**
 * 单元格格式化公共能力
 *
 * 供「展示型列」（链接 / 标签 / 进度 / 头像）共用：模板占位替换、URL 安全校验、
 * 列表值归一化。放在 trait 中而非基类，是为了让展示型列与表单控件列
 * （FieldColumn 族）各自保持独立、互不干扰。
 */
trait CellFormatting
{
    /**
     * 模板占位替换：把 "{field}" 替换为当前行该字段的值
     *
     * 仅做字符串替换，不做 HTML 转义 —— 调用方必须把结果交给 Html::escape
     * 后再写入属性，避免 {field} 中的引号破坏属性边界。
     *
     * @param  string  $template  含 {field} 占位的模板
     * @param  mixed  $row  整行数据
     * @return string 替换结果
     */
    protected function tpl(string $template, mixed $row): string
    {
        if (! str_contains($template, '{')) {
            return $template;
        }

        return (string) preg_replace_callback('/\{([A-Za-z0-9_.\-]+)\}/', function (array $matches) use ($row): string {
            $value = static::valueOf($row, $matches[1]);

            return is_scalar($value) ? (string) $value : '';
        }, $template);
    }

    /**
     * URL 安全校验（协议白名单）
     *
     * 允许：相对路径、http(s)://、协议相对 //、mailto:、tel:，
     * 其余伪协议（javascript: / vbscript: / data: 等）一律替换为兜底值，
     * 防止列值来自数据库时形成 XSS 汇点。
     *
     * @param  mixed  $url  原始地址
     * @param  string  $default  非法时的兜底值
     * @return string 可安全写入 href/src 的地址
     */
    protected function safeUrl(mixed $url, string $default = '#'): string
    {
        $text = is_scalar($url) ? trim((string) $url) : '';
        if ($text === '') {
            return $default;
        }
        // 显式伪协议：仅放行白名单，其余（含 javascript:/data:）直接兜底
        if (preg_match('#^([a-zA-Z][a-zA-Z0-9+.\-]*):#', $text, $matches) === 1) {
            $scheme = strtolower($matches[1]);
            if (! in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
                return $default;
            }
        }

        return $text;
    }

    /**
     * 值转列表（数组原样、标量按分隔符切分）
     *
     * @param  mixed  $value  原始值（数组 / "a,b" / "a;b" / "a，b"）
     * @param  int  $limit  最多保留项数（0 = 不限制）
     * @return array<int,string> 去空后的字符串列表
     */
    protected function toList(mixed $value, int $limit = 0): array
    {
        if (is_array($value)) {
            $items = $value;
        } elseif (is_scalar($value)) {
            $items = preg_split('/[,，;；|]/u', (string) $value) ?: [];
        } else {
            $items = [];
        }
        $out = [];
        foreach ($items as $item) {
            if (! is_scalar($item)) {
                continue;
            }
            $text = trim((string) $item);
            if ($text === '') {
                continue;
            }
            $out[] = $text;
            if ($limit > 0 && count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /** 标量值转文本（布尔转 1/0，数组/对象收敛为空串） */
    protected function textOf(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /** 布尔真值判定（兼容 1/'1'/true/'on'/'yes'） */
    protected function truthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value != 0;
        }

        return is_string($value) && in_array(strtolower(trim($value)), ['1', 'true', 'on', 'yes', 'y'], true);
    }
}
