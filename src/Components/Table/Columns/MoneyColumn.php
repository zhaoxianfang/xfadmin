<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use Closure;
use zxf\XfAdmin\Components\Table\Column;
use zxf\XfAdmin\Support\Html;

/**
 * 金额列（千分位 + 货币符号 + 负数语义色）
 *
 * MoneyColumn::make('amount')->label('金额')
 * MoneyColumn::make('total')->label('总额')->currency('$')->decimals(2)->colored()
 */
class MoneyColumn extends Column
{
    protected function defaults(): array
    {
        return parent::defaults() + [
            'currency' => '¥',      // 货币符号（传 '' 关闭）
            'decimals' => 2,        // 小数位
            'colored' => false,     // 负数标红、正数标绿
            'align' => 'end',       // 金额默认右对齐
        ];
    }

    /** 货币符号 */
    public function currency(string $symbol): static
    {
        $this->options['currency'] = $symbol;

        return $this;
    }

    /** 小数位数（0~6） */
    public function decimals(int $decimals): static
    {
        $this->options['decimals'] = max(0, min(6, $decimals));

        return $this;
    }

    /** 正负数语义色 */
    public function colored(bool $colored = true): static
    {
        $this->options['colored'] = $colored;

        return $this;
    }

    public function toArray(): array
    {
        $config = parent::toArray();

        $field = $this->getName();
        $userFormat = $this->options['format'];
        $currency = (string) $this->options['currency'];
        $decimals = (int) $this->options['decimals'];
        $colored = (bool) $this->options['colored'];

        $config['format'] = static function (mixed $row) use ($field, $userFormat, $currency, $decimals, $colored): string {
            $value = is_array($row) ? Html::get($row, $field) : (is_object($row) ? ($row->{$field} ?? null) : null);
            if ($userFormat instanceof Closure) {
                $value = $userFormat($value, $row);
            }
            if ($value === null || $value === '' || ! is_numeric($value)) {
                return '<span class="text-muted">-</span>';
            }
            $number = (float) $value;
            $text = $currency.number_format($number, $decimals, '.', ',');
            $class = $colored ? ($number < 0 ? 'text-danger' : ($number > 0 ? 'text-success' : 'text-muted')) : '';

            return $class === ''
                ? Html::escape($text)
                : '<span class="'.$class.'">'.Html::escape($text).'</span>';
        };
        $config['raw'] = true;

        return $config;
    }
}
