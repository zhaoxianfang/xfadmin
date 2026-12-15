<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Support;

use Closure;
use Traversable;

/**
 * DataTables 服务端数据处理器（框架无关）
 *
 * 使用方只需把「数据 + 请求参数」交给本类，即可获得符合 DataTables
 * serverSide 协议（draw / recordsTotal / recordsFiltered / data）的响应数组，
 * 全局搜索、列搜索、自定义过滤、排序、分页全部由包内完成。
 *
 * 数组数据：
 *   return DataSet::response($rows, $_GET, [
 *       'searchable' => ['name', 'email', 'ip'],          // 全局搜索字段（缺省 = 首行全部标量字段）
 *       'filters'    => [
 *           'status',                                      // 请求参数 status=xx 精确匹配同名字段
 *           'level'   => 'level',                          // 参数名 => 字段名 精确匹配
 *           'keyword' => ['name', 'email'],                // 参数名 => 多字段模糊匹配
 *           'date_from' => fn ($row, $cellValue) => $row['created_at'] >= $cellValue,   // 闭包自定义
 *           // 运算符规则（op）：=  !=  >  >=  <  <=  like  in  not_in  between  date_from  date_to
 *           'score_min'  => ['field' => 'score',      'op' => '>='],
 *           'score_max'  => ['field' => 'score',      'op' => '<='],
 *           'vip'        => ['field' => 'vip_level',  'op' => 'in'],        // 参数值逗号分隔
 *           'reg_from'   => ['field' => 'created_at', 'op' => 'date_from'],
 *           'reg_to'     => ['field' => 'created_at', 'op' => 'date_to'],   // 纯日期自动补 23:59:59
 *           'range'      => ['field' => 'balance',    'op' => 'between'],   // 参数值 "min,max"
 *           'kw'         => ['fields' => ['name', 'email'], 'op' => 'like'],
 *       ],
 *       'transform'  => fn ($row) => $row + ['extra' => '...'],          // 行输出转换
 *   ]);
 *
 * 查询构造器（Laravel Query/Eloquent Builder，鸭子类型自动识别）：
 *   return DataSet::response(User::query(), request()->all(), [...]);
 *
 * 请求参数解析对「空字符串被转为 null」（Laravel ConvertEmptyStringsToNull）、
 * 参数为数组/标量混杂等情况全部做了健壮兜底，避免任何 500。
 */
class DataSet
{
    /** DataTables 协议保留参数，不参与自定义过滤 */
    protected const RESERVED = ['draw', 'start', 'length', 'search', 'order', 'columns', '_', '_token', 'xfc', 'xfo', 'xfs'];

    /** 单页最大条数（防御 length=-1 / 超大值拖垮服务） */
    public static int $maxLength = 1000;

    // ------------------------------------------------------------------
    // 入口
    // ------------------------------------------------------------------

    /**
     * 生成 DataTables serverSide 协议响应数组
     *
     * @param  iterable|object  $rows  数组数据 / Traversable / Laravel 查询构造器
     * @param  array  $params  请求参数（如 $_GET、request()->all()）
     * @param  array  $options  searchable | filters | transform
     */
    public static function response(iterable|object $rows, array $params = [], array $options = []): array
    {
        $req = self::parseRequest($params);

        // Laravel Query/Eloquent Builder（鸭子类型：有 count + forPage + get）
        if (is_object($rows) && ! $rows instanceof Traversable
            && method_exists($rows, 'count') && method_exists($rows, 'forPage') && method_exists($rows, 'get')) {
            return self::fromBuilder($rows, $req, $params, $options);
        }

        $data = is_array($rows) ? array_values($rows) : iterator_to_array($rows, false);

        return self::fromArray($data, $req, $params, $options);
    }

    /**
     * 将 Laravel 的 LengthAwarePaginator / Paginator / CursorPaginator（鸭子类型）转换为
     * DataTables serverSide 协议响应（服务端已完成过滤/排序/分页的场景，直接透传）。
     *
     * 与 response() 的区别：response() 接收「未分页的查询构造器/数组」并在包内完成
     * 搜索/过滤/排序/分页；本方法接收「已经分页好的分页器实例」，只做协议映射：
     *   draw            = 请求 draw
     *   recordsTotal    = total()
     *   recordsFiltered = total()（已过滤后的总数）
     *   data            = items()（经 transform 转换）
     *
     * 典型用法（Laravel 控制器内）：
     *   $paginator = User::query()->where('status', 1)->paginate(15);
     *   return response()->json(XfAdmin::dataResponseFromPaginator($paginator, request()->all()));
     *
     * @param  object  $paginator  Laravel 分页器（含 total/items/currentPage/perPage）
     * @param  array  $params  请求参数（取 draw）
     * @param  array  $options  transform: fn ($items)：对最终页数据逐行或整体转换
     * @return array DataTables 协议数组
     */
    public static function fromPaginator(object $paginator, array $params = [], array $options = []): array
    {
        $draw = self::int($params['draw'] ?? null, 1);

        $items = method_exists($paginator, 'items')
            ? $paginator->items()
            : (method_exists($paginator, 'getCollection') ? $paginator->getCollection()->all() : []);

        if ($items instanceof Traversable) {
            $items = iterator_to_array($items, false);
        }
        $items = is_array($items) ? array_values($items) : [];

        $items = self::transformRows($items, $options);

        $total = method_exists($paginator, 'total') ? (int) $paginator->total() : count($items);

        return [
            'draw' => $draw,
            'recordsTotal' => $total,
            'recordsFiltered' => $total,
            'data' => $items,
        ];
    }

    // ------------------------------------------------------------------
    // 请求解析（全面容错）
    // ------------------------------------------------------------------

    /** 安全取标量字符串（null / 数组 / 标量 全兼容） */
    public static function str(mixed $value, string $default = ''): string
    {
        if (is_scalar($value)) {
            return trim((string) $value);
        }

        return $default;
    }

    /** 安全取整数 */
    public static function int(mixed $value, int $default = 0): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }

    /** 解析 DataTables 请求参数为规范结构 */
    public static function parseRequest(array $params): array
    {
        $params = self::expandCompact($params);

        $length = self::int($params['length'] ?? null, 10);
        if ($length < 0 || $length > self::$maxLength) {
            $length = self::$maxLength;
        }

        // 全局搜索：search[value]（可能为 null / 字符串 / 数组）
        $search = $params['search'] ?? null;
        $searchValue = is_array($search) ? self::str($search['value'] ?? null) : self::str($search);

        // 列定义与列搜索
        $columns = [];
        foreach ((array) ($params['columns'] ?? []) as $index => $col) {
            if (! is_array($col)) {
                continue;
            }
            $colSearch = $col['search'] ?? null;
            $columns[(int) $index] = [
                'data' => self::str($col['data'] ?? null),
                'searchable' => self::str($col['searchable'] ?? 'true') !== 'false',
                'orderable' => self::str($col['orderable'] ?? 'true') !== 'false',
                'search' => is_array($colSearch) ? self::str($colSearch['value'] ?? null) : self::str($colSearch),
            ];
        }

        // 排序
        $order = [];
        foreach ((array) ($params['order'] ?? []) as $orderItem) {
            if (! is_array($orderItem)) {
                continue;
            }
            $idx = self::int($orderItem['column'] ?? null, -1);
            if ($idx >= 0 && isset($columns[$idx]) && $columns[$idx]['orderable'] && $columns[$idx]['data'] !== '') {
                $order[] = [
                    'field' => $columns[$idx]['data'],
                    'dir' => strtolower(self::str($orderItem['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc',
                ];
            }
        }

        return [
            'draw' => self::int($params['draw'] ?? null, 1),
            'start' => max(0, self::int($params['start'] ?? null, 0)),
            'length' => $length,
            'search' => $searchValue,
            'columns' => $columns,
            'order' => $order,
        ];
    }

    /**
     * 还原前端压缩协议（xfadmin.js 在 serverSide 模式默认压缩，避免多列表格
     * 的原生 columns/order/search 数组参数超长触发 WAF / URL 长度 403、414）：
     *   xfc = data:searchable:orderable[:search] 以 | 连接（值经 encodeURIComponent）
     *   xfo = 列序号:d|列序号:a
     *   xfs = 全局搜索关键词
     */
    protected static function expandCompact(array $params): array
    {
        if (isset($params['xfc']) && empty($params['columns'])) {
            $columns = [];
            foreach (explode('|', self::str($params['xfc'])) as $index => $spec) {
                if ($spec === '') {
                    continue;
                }
                $parts = explode(':', $spec);
                $columns[$index] = [
                    'data' => rawurldecode($parts[0] ?? ''),
                    'searchable' => ($parts[1] ?? '1') === '1' ? 'true' : 'false',
                    'orderable' => ($parts[2] ?? '1') === '1' ? 'true' : 'false',
                    'search' => ['value' => rawurldecode($parts[3] ?? '')],
                ];
            }
            $params['columns'] = $columns;
        }
        if (isset($params['xfo']) && empty($params['order'])) {
            $order = [];
            foreach (explode('|', self::str($params['xfo'])) as $spec) {
                if ($spec === '') {
                    continue;
                }
                [$idx, $dir] = array_pad(explode(':', $spec, 2), 2, 'a');
                $order[] = ['column' => $idx, 'dir' => $dir === 'd' ? 'desc' : 'asc'];
            }
            $params['order'] = $order;
        }
        if (isset($params['xfs']) && empty($params['search'])) {
            $params['search'] = ['value' => self::str($params['xfs'])];
        }

        return $params;
    }

    // ------------------------------------------------------------------
    // 数组数据管线
    // ------------------------------------------------------------------

    /**
     * from Array（protected静态方法）
     *
     * @param  array  $data  data
     * @param  array  $req  req
     * @param  array  $params  params
     * @param  array  $options  options
     * @return array result
     */
    protected static function fromArray(array $data, array $req, array $params, array $options): array
    {
        $total = count($data);

        // 1. 自定义过滤
        $data = self::applyFilters($data, $params, $options);

        // 2. 全局搜索
        $searchable = self::searchableFields($data, $req, $options);
        if ($req['search'] !== '' && $searchable !== []) {
            $kw = mb_strtolower($req['search']);
            $data = array_values(array_filter($data, function ($row) use ($kw, $searchable) {
                foreach ($searchable as $field) {
                    if (self::contains(self::field($row, $field), $kw)) {
                        return true;
                    }
                }

                return false;
            }));
        }

        // 3. 列搜索
        foreach ($req['columns'] as $col) {
            if ($col['search'] !== '' && $col['data'] !== '') {
                $kw = mb_strtolower($col['search']);
                $data = array_values(array_filter($data, fn ($row) => self::contains(self::field($row, $col['data']), $kw)));
            }
        }

        $filtered = count($data);

        // 4. 排序（支持多列）
        if ($req['order'] !== []) {
            usort($data, function ($rowA, $rowB) use ($req) {
                foreach ($req['order'] as $orderItem) {
                    $va = self::field($rowA, $orderItem['field']);
                    $vb = self::field($rowB, $orderItem['field']);
                    $cmp = (is_numeric($va) && is_numeric($vb)) ? ($va <=> $vb) : strnatcasecmp((string) self::scalar($va), (string) self::scalar($vb));
                    if ($cmp !== 0) {
                        return $orderItem['dir'] === 'desc' ? -$cmp : $cmp;
                    }
                }

                return 0;
            });
        }

        // 5. 分页（length<=0 与查询构造器管线保持一致：按单页上限兜底，避免无界输出）
        $page = array_slice($data, $req['start'], $req['length'] > 0 ? $req['length'] : self::$maxLength);

        // 6. 行转换
        $page = self::transformRows($page, $options);

        return [
            'draw' => $req['draw'],
            'recordsTotal' => $total,
            'recordsFiltered' => $filtered,
            'data' => $page,
        ];
    }

    /** 应用 filters 选项定义的自定义过滤 */
    protected static function applyFilters(array $data, array $params, array $options): array
    {
        foreach ((array) ($options['filters'] ?? []) as $key => $def) {
            // ['status', ...] 形式：参数名与字段名一致，精确匹配
            if (is_int($key)) {
                $key = (string) $def;
                $def = $key;
            }
            if (in_array($key, self::RESERVED, true)) {
                continue;
            }
            $value = self::str($params[$key] ?? null);
            if ($value === '') {
                continue;
            }
            if ($def instanceof Closure) {
                $data = array_values(array_filter($data, fn ($row) => (bool) $def($row, $value)));
            } elseif (($opDef = self::normalizeOpDef($key, $def)) !== null) {
                // 运算符规则过滤
                $data = array_values(array_filter(
                    $data,
                    fn ($row) => self::opMatchRow($row, $opDef['fields'], $opDef['op'], $value)
                ));
            } elseif (is_array($def)) {
                // 多字段模糊匹配
                $kw = mb_strtolower($value);
                $data = array_values(array_filter($data, function ($row) use ($def, $kw) {
                    foreach ($def as $field) {
                        if (self::contains(self::field($row, (string) $field), $kw)) {
                            return true;
                        }
                    }

                    return false;
                }));
            } else {
                // 单字段精确匹配
                $field = (string) $def;
                $data = array_values(array_filter($data, fn ($row) => (string) self::scalar(self::field($row, $field)) === $value));
            }
        }

        return $data;
    }

    /** 计算全局搜索字段：options.searchable > 请求列 searchable > 首行标量字段 */
    protected static function searchableFields(array $data, array $req, array $options): array
    {
        if (! empty($options['searchable'])) {
            return array_values((array) $options['searchable']);
        }
        $fields = [];
        foreach ($req['columns'] as $col) {
            if ($col['searchable'] && $col['data'] !== '') {
                $fields[] = $col['data'];
            }
        }
        if ($fields !== []) {
            return $fields;
        }
        $first = $data[0] ?? null;
        if (is_array($first)) {
            foreach ($first as $key => $cellValue) {
                if (is_scalar($cellValue) || $cellValue === null) {
                    $fields[] = (string) $key;
                }
            }
        }

        return $fields;
    }

    /** 行输出转换 */
    protected static function transformRows(array $rows, array $options): array
    {
        $transform = $options['transform'] ?? null;
        if ($transform instanceof Closure) {
            $rows = array_map($transform, $rows);
        }

        return array_values(array_map(
            fn ($row) => is_object($row) && method_exists($row, 'toArray') ? $row->toArray() : $row,
            $rows
        ));
    }

    // ------------------------------------------------------------------
    // Laravel 查询构造器管线（鸭子类型，不强依赖 Laravel）
    // ------------------------------------------------------------------

    /**
     * from Builder（protected静态方法）
     *
     * @param  object  $query  query
     * @param  array  $req  req
     * @param  array  $params  params
     * @param  array  $options  options
     * @return array result
     */
    protected static function fromBuilder(object $query, array $req, array $params, array $options): array
    {
        $total = (int) (clone $query)->count();

        // 自定义过滤
        foreach ((array) ($options['filters'] ?? []) as $key => $def) {
            if (is_int($key)) {
                $key = (string) $def;
                $def = $key;
            }
            if (in_array($key, self::RESERVED, true)) {
                continue;
            }
            $value = self::str($params[$key] ?? null);
            if ($value === '') {
                continue;
            }
            if ($def instanceof Closure) {
                $def($query, $value);
            } elseif (($opDef = self::normalizeOpDef($key, $def)) !== null) {
                self::applyOpToBuilder($query, $opDef['fields'], $opDef['op'], $value);
            } elseif (is_array($def)) {
                $fields = $def;
                $query->where(function ($subQuery) use ($fields, $value) {
                    foreach ($fields as $field) {
                        $subQuery->orWhere((string) $field, 'like', '%'.addcslashes($value, '%_\\').'%');
                    }
                });
            } else {
                $query->where((string) $def, '=', $value);
            }
        }
        // 全局搜索
        $searchable = (array) ($options['searchable'] ?? []);
        if ($searchable === []) {
            foreach ($req['columns'] as $col) {
                if ($col['searchable'] && $col['data'] !== '') {
                    $searchable[] = $col['data'];
                }
            }
        }
        if ($req['search'] !== '' && $searchable !== []) {
            $kw = '%'.addcslashes($req['search'], '%_\\').'%';
            $query->where(function ($subQuery) use ($searchable, $kw) {
                foreach ($searchable as $field) {
                    $safe = self::safeColumn((string) $field);
                    if ($safe === null) {
                        continue;
                    }
                    $subQuery->orWhere($safe, 'like', $kw);
                }
            });
        }

        // 列搜索
        foreach ($req['columns'] as $col) {
            $field = self::safeColumn($col['data']);
            if ($field !== null && $col['search'] !== '') {
                $query->where($field, 'like', '%'.addcslashes($col['search'], '%_\\').'%');
            }
        }

        $filtered = (int) (clone $query)->count();

        // 排序
        foreach ($req['order'] as $orderItem) {
            $field = self::safeColumn($orderItem['field']);
            if ($field !== null) {
                $query->orderBy($field, $orderItem['dir']);
            }
        }

        // 分页
        $length = $req['length'] > 0 ? $req['length'] : self::$maxLength;
        $page = (int) floor($req['start'] / $length) + 1;
        $rows = $query->forPage($page, $length)->get();
        $rows = is_array($rows) ? $rows : (method_exists($rows, 'all') ? $rows->all() : iterator_to_array($rows, false));

        return [
            'draw' => $req['draw'],
            'recordsTotal' => $total,
            'recordsFiltered' => $filtered,
            'data' => self::transformRows($rows, $options),
        ];
    }

    // ------------------------------------------------------------------
    // 运算符过滤（op）
    // ------------------------------------------------------------------

    /** 识别 op 规则定义：数组且含 op / field / fields 任一键 */
    protected static function normalizeOpDef(string $key, mixed $def): ?array
    {
        if (! is_array($def) || (! isset($def['op']) && ! isset($def['field']) && ! isset($def['fields']))) {
            return null;
        }
        $fields = isset($def['fields'])
            ? array_values(array_map('strval', (array) $def['fields']))
            : [(string) ($def['field'] ?? $key)];

        return ['op' => strtolower(self::str($def['op'] ?? '=', '=')), 'fields' => $fields];
    }

    /** 数值感知比较：双方均为数字按数值比较，否则按字符串比较 */
    protected static function compare(mixed $rowValue, string $value): int
    {
        $rv = self::scalar($rowValue);
        if (is_numeric($rv) && is_numeric($value)) {
            return (float) $rv <=> (float) $value;
        }

        return strcmp((string) $rv, $value);
    }

    /** 纯日期(Y-m-d)的 date_to 上界自动补齐当天末尾，保证包含当天数据 */
    protected static function dateToUpper(string $value): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value.' 23:59:59' : $value;
    }

    /** 数组管线：行是否满足 op 规则（like 为多字段 OR，其余作用于首字段） */
    protected static function opMatchRow(mixed $row, array $fields, string $op, string $value): bool
    {
        if ($op === 'like') {
            $kw = mb_strtolower($value);
            foreach ($fields as $field) {
                if (self::contains(self::field($row, $field), $kw)) {
                    return true;
                }
            }

            return false;
        }

        $rv = self::field($row, $fields[0] ?? '');

        return match ($op) {
            '=', 'eq' => (string) self::scalar($rv) === $value,
            '!=', 'neq' => (string) self::scalar($rv) !== $value,
            '>', 'gt' => self::compare($rv, $value) > 0,
            '>=', 'gte' => self::compare($rv, $value) >= 0,
            '<', 'lt' => self::compare($rv, $value) < 0,
            '<=', 'lte' => self::compare($rv, $value) <= 0,
            'in' => in_array((string) self::scalar($rv), array_map('trim', explode(',', $value)), true),
            'not_in' => ! in_array((string) self::scalar($rv), array_map('trim', explode(',', $value)), true),
            'between' => self::betweenMatch($rv, $value),
            'date_from' => self::compare($rv, $value) >= 0,
            'date_to' => self::compare($rv, self::dateToUpper($value)) <= 0,
            default => (string) self::scalar($rv) === $value,
        };
    }

    /** between："min,max"，缺省一端时退化为单边比较 */
    protected static function betweenMatch(mixed $rowValue, string $value): bool
    {
        [$min, $max] = array_pad(array_map('trim', explode(',', $value, 2)), 2, '');
        if ($min !== '' && self::compare($rowValue, $min) < 0) {
            return false;
        }
        if ($max !== '' && self::compare($rowValue, $max) > 0) {
            return false;
        }

        return true;
    }

    /** 查询构造器管线：应用 op 规则 */
    protected static function applyOpToBuilder(object $query, array $fields, string $op, string $value): void
    {
        $field = $fields[0] ?? '';
        if ($field === '' && $op !== 'like') {
            return;
        }
        switch ($op) {
            case 'like':
                $kw = '%'.addcslashes($value, '%_\\').'%';
                $query->where(function ($subQuery) use ($fields, $kw) {
                    foreach ($fields as $fieldName) {
                        $subQuery->orWhere($fieldName, 'like', $kw);
                    }
                });
                break;
            case 'in':
                $query->whereIn($field, array_map('trim', explode(',', $value)));
                break;
            case 'not_in':
                $query->whereNotIn($field, array_map('trim', explode(',', $value)));
                break;
            case 'between':
                [$min, $max] = array_pad(array_map('trim', explode(',', $value, 2)), 2, '');
                if ($min !== '') {
                    $query->where($field, '>=', $min);
                }
                if ($max !== '') {
                    $query->where($field, '<=', $max);
                }
                break;
            case 'date_from':
                $query->where($field, '>=', $value);
                break;
            case 'date_to':
                $query->where($field, '<=', self::dateToUpper($value));
                break;
            case 'gt':
                $query->where($field, '>', $value);
                break;
            case 'gte':
                $query->where($field, '>=', $value);
                break;
            case 'lt':
                $query->where($field, '<', $value);
                break;
            case 'lte':
                $query->where($field, '<=', $value);
                break;
            case 'neq':
                $query->where($field, '!=', $value);
                break;
            case 'eq':
                $query->where($field, '=', $value);
                break;
            default:
                // 原生 SQL 运算符（= != > >= < <=）
                $query->where($field, in_array($op, ['=', '!=', '>', '>=', '<', '<='], true) ? $op : '=', $value);
        }
    }

    // ------------------------------------------------------------------
    // 工具
    // ------------------------------------------------------------------

    /**
     * 安全列名（SQL 注入纵深防护）
     *
     * orderBy / where 的列名参数在 Laravel 中不参与参数绑定（仅 wrap 标识符），
     * 而前端可控的排序/搜索字段（$columns[i]['data']、压缩协议 xfc 的 data）
     * 会直接进入该参数。本方法仅放行「字母/数字/下划线/英文点（表名.列名）」形式，
     * 拒绝含空格、括号、分号、注释符等任意输入，作为查询构造器管线的最后一道护栏。
     *
     * @return string|null 合法列名，否则 null（调用方应跳过该条件）
     */
    public static function safeColumn(string $name): ?string
    {
        return preg_match('/^[a-zA-Z_][a-zA-Z0-9_.]*$/', $name) === 1 ? $name : null;
    }

    /** 取行字段（支持 a.b.c 点语法、数组/对象） */
    public static function field(mixed $row, string $key): mixed
    {
        if (is_array($row)) {
            return Html::get($row, $key);
        }
        if (is_object($row)) {
            foreach (explode('.', $key) as $seg) {
                if (is_array($row)) {
                    $row = $row[$seg] ?? null;
                } elseif (is_object($row)) {
                    $row = $row->{$seg} ?? null;
                } else {
                    return null;
                }
            }

            return $row;
        }

        return null;
    }

    /**
     * scalar（protected静态方法）
     *
     * @param  mixed  $value  value
     * @return string|int|float result
     */
    protected static function scalar(mixed $value): string|int|float
    {
        if (is_scalar($value)) {
            return is_bool($value) ? (int) $value : $value;
        }

        return $value === null ? '' : (string) json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    /**
     * contains（protected静态方法）
     *
     * @param  mixed  $value  value
     * @param  string  $lowerKeyword  lower Keyword
     * @return bool result
     */
    protected static function contains(mixed $value, string $lowerKeyword): bool
    {
        $str = mb_strtolower((string) self::scalar($value));

        return $str !== '' && str_contains($str, $lowerKeyword);
    }
}
