<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use Closure;
use DateTimeInterface;
use Throwable;
use zxf\XfAdmin\Components\Table\Column;
use zxf\XfAdmin\Support\Html;

/**
 * 日期时间列
 *
 * DateColumn::make('created_at')->label('创建时间')                 // 默认 Y-m-d H:i:s
 * DateColumn::make('birthday')->formatDate('Y-m-d')                 // 只显示日期
 * DateColumn::make('updated_at')->relative()                        // 相对时间（3 分钟前）
 */
class DateColumn extends Column
{
    protected function defaults(): array
    {
        return parent::defaults() + [
            'date_format' => 'Y-m-d H:i:s',
            'relative' => false,   // 相对时间（依赖前端/服务端时区一致）
            'empty' => '-',
        ];
    }

    /** 仅日期格式 */
    public function formatDate(string $format = 'Y-m-d'): static
    {
        $this->options['date_format'] = $format;

        return $this;
    }

    /** 相对时间（1 分钟前 / 2 天前） */
    public function relative(bool $relative = true): static
    {
        $this->options['relative'] = $relative;

        return $this;
    }

    public function toArray(): array
    {
        $config = parent::toArray();

        $field = $this->getName();
        $userFormat = $this->options['format'];
        $format = (string) $this->options['date_format'];
        $relative = (bool) $this->options['relative'];
        // 父类 defaults 的 empty 为 null（表示「不自定义占位」），此处回落 '-' 更符合表格习惯
        $empty = $this->options['empty'] === null ? '-' : (string) $this->options['empty'];

        $config['format'] = static function (mixed $row) use ($field, $userFormat, $format, $relative, $empty): string {
            $value = is_array($row) ? Html::get($row, $field) : (is_object($row) ? ($row->{$field} ?? null) : null);
            if ($userFormat instanceof Closure) {
                $value = $userFormat($value, $row);
            }
            $time = DateColumn::toTimestamp($value);
            if ($time === null) {
                // 空值使用 '' 而不是 '-'（避免与表格统一空占位冲突时出现双横线）
                return $empty === '' ? '' : '<span class="text-muted">'.Html::escape($empty).'</span>';
            }
            $text = $relative ? DateColumn::humanDiff($time) : date($format, $time);

            return '<span title="'.Html::escape(date('Y-m-d H:i:s', $time)).'">'.Html::escape($text).'</span>';
        };
        $config['raw'] = true;

        return $config;
    }

    /** 值 → 时间戳（支持 DateTime/numeric string/数字，非法返回 null） */
    private static function toTimestamp(mixed $value): ?int
    {
        if ($value instanceof DateTimeInterface) {
            return $value->getTimestamp();
        }
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $number = (int) $value;
            // 10 位为秒、13 位为毫秒
            return $number > 9999999999 ? (int) floor($number / 1000) : $number;
        }
        if (is_string($value) && trim($value) !== '' && trim($value) !== '0000-00-00 00:00:00') {
            try {
                return (new \DateTimeImmutable($value))->getTimestamp();
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    /** 人类可读时间差（不依赖 intl 扩展，纯 PHP 实现，保证离线可用） */
    private static function humanDiff(int $time): string
    {
        $diff = time() - $time;
        $abs = abs($diff);
        $future = $diff < 0;
        $units = [
            [31536000, '年'], [2592000, '个月'], [604800, '周'],
            [86400, '天'], [3600, '小时'], [60, '分钟'],
        ];
        foreach ($units as [$seconds, $label]) {
            if ($abs >= $seconds) {
                return ($future ? '' : '').floor($abs / $seconds).$label.($future ? '后' : '前');
            }
        }

        return $future ? '即将' : '刚刚';
    }
}
