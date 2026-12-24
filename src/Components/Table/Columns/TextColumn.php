<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use Closure;
use zxf\XfAdmin\Components\Table\Column;
use zxf\XfAdmin\Support\Html;

/**
 * 文本列（默认列类型）
 *
 * TextColumn::make('name')->label('姓名')->sortable()->searchable()
 * TextColumn::make('remark')->label('备注')->limit(24)      // 超长截断并加省略号
 * TextColumn::make('title')->format(fn ($v) => strtoupper((string) $v))  // 自定义格式化
 *
 * 安全约定：标量值一律 Html::escape 转义；若格式化闭包返回的是可信 HTML 片段，
 * 由调用方自行负责（闭包属开发期可信代码，非用户输入）。
 */
class TextColumn extends Column
{
    protected function defaults(): array
    {
        return parent::defaults() + [
            'limit' => null,        // 截断字符数（null 不截断）
            'suffix' => '…',      // 截断后缀
            'prefix' => '',
            'bold' => false,
        ];
    }

    /**
     * 截断长度（按字符而非字节计数，中文不会被截成半个字）
     *
     * @param  int  $limit  最大字符数（<=0 表示不截断）
     */
    public function limit(int $limit, string $suffix = '…'): static
    {
        $this->options['limit'] = $limit > 0 ? $limit : null;
        $this->options['suffix'] = $suffix;

        return $this;
    }

    /** 前缀（如 ¥、#） */
    public function prefix(string $prefix): static
    {
        $this->options['prefix'] = $prefix;

        return $this;
    }

    /** 加粗强调 */
    public function bold(bool $bold = true): static
    {
        $this->options['bold'] = $bold;

        return $this;
    }

    public function toArray(): array
    {
        $config = parent::toArray();

        $field = $this->getName();
        $userFormat = $this->options['format'];
        $limit = is_int($this->options['limit']) ? $this->options['limit'] : null;
        $suffix = (string) $this->options['suffix'];
        $prefix = (string) $this->options['prefix'];
        $bold = (bool) $this->options['bold'];

        $config['format'] = static function (mixed $row) use ($field, $userFormat, $limit, $suffix, $prefix, $bold): string {
            $value = is_array($row) ? Html::get($row, $field) : (is_object($row) ? ($row->{$field} ?? null) : null);
            // 自定义格式化优先（入参统一为 (值, 整行)）
            if ($userFormat instanceof Closure) {
                $value = $userFormat($value, $row);
            }
            if (! is_scalar($value)) {
                return '';
            }
            $text = $prefix.(string) $value;
            if ($limit !== null && $text !== '' && mb_strlen($text, 'UTF-8') > $limit) {
                $text = mb_substr($text, 0, $limit, 'UTF-8').$suffix;
            }
            $html = Html::escape($text);

            return $bold ? '<span class="fw-semibold">'.$html.'</span>' : $html;
        };
        $config['raw'] = true;

        return $config;
    }
}
