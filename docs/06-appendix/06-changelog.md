# 更新日志

本文档记录 XfAdmin 的版本迭代。版本号遵循语义化版本（MAJOR.MINOR.PATCH）。

---

## 2026-12-15 全面审计 + PHP 8.6 / Laravel 13 兼容 + 组件与集成扩展

### PHP 8.6 兼容性与类型健壮性（全组件 fuzz 零告警）

- `Component` 新增安全读取助手：`stringOpt()` / `intOpt()` / `floatOpt()`
  （误传数组/不可字符串化对象/非数值时回退默认值），并批量替换组件内
  `(string) $this->get(...)` / `(int) $this->get(...)` / `(float) $this->get(...)`
  （共 ~100 处），彻底消除 PHP 8.x 的 `Array to string conversion` /
  `Object of class ... could not be converted to int/float` 告警。
- `Component::raw()` 对不可字符串化对象（stdClass/匿名对象）不再抛 `Error`，回退 JSON 文本；
  `Component::render()` 过滤非字符串插件名，`Assets::plugin(string ...$names)` 不再因
  误传数组元素抛 `TypeError`；`bool` 值在 raw 槽位输出 `1`/`''` 而非 `1`/`0` 噪声。
- 修复 `MetricCard` / `Countdown` / `Sales` / `ProductViews` / `ProfileHeader` / `ProductCard` /
  `DataTableToolbar` / `AuthPage` / `FileManager` / `StatMiniSparkline` / `Form` / `Tags` /
  `GoogleMap` / `DataTable` / `CodeBlock` / `ImportExport` / `Landing` / `Skeleton` / `Tooltip` /
  `Popover` / `Ratio` / `IconSet` / `SearchBox` / `Toolbar` / `Toggle` / `EmptyState` 等组件
  在非法类型配置下的告警与致命错误（统一改走 `Html::cls()` 或安全类型判断）。
- `tests/audit.php` 移除已弃用的 `ReflectionMethod::setAccessible()`（PHP 8.5+ 弃用）。
- `tests/regression.php` 新增「全组件选项误传数组/对象/字符串」fuzz 断言：所有 242 个注册别名
  在三种载荷下 0 PHP 告警、0 抛错（`raw()` 对象回退 JSON 与 `stringOpt/intOpt/floatOpt`
  安全助手另有专项断言）。

### Laravel 11 / 12 / 13 集成增强（Laravel 优先）

- `XfAdminServiceProvider` 重构为带守卫的分阶段 boot：`registerPublishes()` /
  `registerAssetRoute()` / `registerBladeDirectives()` / `registerOctaneReset()` /
  `registerAboutCommand()`，`AboutCommand` 与 `InstalledVersions` 缺失时静默降级。
- 自动接线 Laravel 原生能力：
  - CSRF：自动注册 `csrf_token()` 解析器（表单组件自带 `_token`，无需再手工 `setCsrfResolver`）；
  - 路由名：自动注册 `route()` 解析器（`XfAdmin::assetRoute('@admin.dashboard')` 可用）；
  - 校验错误：自动注册 `session('errors')` 解析器 → `XfAdmin::validationErrors()` / `validationError()`。
- 新增 Blade 指令：`@xfToasts`（把 `session('success'|'error'|'warning'|'info'|'status')` 渲染为已转义
  Toast 组）、`@xfError('email')`（输出字段错误）、`@xfOld('email', '默认')`（读取 old 输入）。
  实现类 `zxf\XfAdmin\Laravel\BladeHelpers`（不依赖 Laravel 类型，函数存在性守卫）。
- 新增 `XfAdmin::dataResponseFromPaginator($paginator, $params, $options)`：
  把 Laravel `LengthAwarePaginator` / `Paginator`（鸭子类型）转换为 DataTables serverSide 协议
  响应（draw / recordsTotal / recordsFiltered / data，支持 `transform` 行转换）。
- ThinkPHP `Service` 对称接入：`request()->token()` → CSRF 解析器；`session('errors')` → 校验解析器。
- `composer.json` 描述与 `docs/01-getting-started/01-installation.md`、`README.md` 同步声明
  **PHP ≥ 8.2（兼容至 8.6）**、**Laravel 11 / 12 / 13**。

### 组件与功能扩展（+5 组件，230 类 / 242 别名）

| 别名 | 类 | 说明 |
| --- | --- | --- |
| `formErrorSummary` | `UI\FormErrorSummary` | 表单校验错误汇总（Laravel `$errors->any()` 场景），`errors` 显式传或自动读校验解析器 `fields` |
| `trendBadge` | `UI\TrendBadge` | 涨跌趋势徽标（箭头 + 百分比 + 语义色，支持 `up_is_good` 反转） |
| `keyValueList` | `UI\KeyValueList` | 紧凑键值对列表（`<dl>`，空值占位/徽标/斑马纹） |
| `statTile` | `Data\StatTile` | 迷你统计块（图标 + 数值 + 标签 + 可选趋势/链接） |
| `resultPage` | `Layout\ResultPage` | 结果反馈页块（成功/失败/警告/信息 + 详情键值对 + 操作按钮） |

- 注册表 `XfAdmin::$components` 与 `@method` 注解同步；`tools/gen_component_docs.php`
  分组补入新组件并重新生成 `docs/03-component-reference/` 与 `docs/06-appendix/01-component-index.md`。
- 统计基线同步：组件类 **230**（`src/Components/**.php` 232 个 − 基类 − trait）、
  注册别名 **242**、`docs` 章节 242 条、文档内部链接 713 个全部有效。

---

## 2026-11-25 v1.0.4 组件健壮性加固 + 站点图标统一

### 版本号与发布

- `config/xfadmin.php` / `XfAdmin::VERSION` 同步为 `1.0.4`，`composer.json` 仍按规范**不写 version 字段**；
  源码包打 `v1.0.4` tag，项目侧通过 `composer update zxf/xfadmin` 对齐 `composer.lock` 引用。
- `laravel/passport` 已升级到 `v13.12.0`，`phpseclib/phpseclib` 随之解析到 `4.0.4`，此前记录的 `4.0.1` 漏洞风险已解除。

### 站点图标（favicon）

- `XfAdmin::page()` / `XfAdmin::authPage()` / `XfAdmin::lockScreen()` 三套完整 HTML 文档组件
  统一使用 `Component::faviconUrl()` 解析站点图标，**默认使用项目 `public/favicon.ico`（输出 `/favicon.ico`）**，
  不再指向扩展包内置 `images/favicon.ico`，避免后台页面与项目品牌图标不一致。
- 优先级：组件参数 `favicon` → 全局配置 `brand.favicon` → 项目默认 `/favicon.ico`；
  `false` / `''` 显式关闭 `<link rel="shortcut icon">`；以 `/` 开头按项目 public 路径输出；
  相对路径仍按包内 images/ 资源解析（`images/favicon.ico` 自动去重前缀）；
  `javascript:` 等非图片伪协议与数组/不可字符串化对象一律回退项目默认，杜绝 Warning 与 XSS。

### 组件健壮性与交互修复

**PHP 组件层（第二批加固）**
- `Component` 新增 `scalarText()`，并让 `cssLen/cssRatio/cssColor/cssBackground/safeCssValue/img/iconClass/safeUrl/uid/resolveId`
  统一拒绝数组与不可字符串化对象；`faviconUrl()` 支持全局配置 `false` 关闭图标，非法协议一律回退 `/favicon.ico`。
- 表单字段组件（Input/Select/Textarea/Editor/Upload/Tags/Check 等）统一改走 `resolveId('xf-*')`，
  消除 11 处直接读取 `attributes['id']` 的类型风险与 id 漂移。
- CommandPalette / DropzoneUpload 的内联初始化脚本 key 绑定实例 id，并对 JSON 增加 `JSON_HEX_APOS|JSON_HEX_QUOT`；
  多实例同页不再互相覆盖，含引号的配置不再破坏 JS 字符串。
- `VideoEmbed` 的 `<iframe>` 补 `title`；`Button` 图标按钮 `aria-label` 经 `scalarOpt()`；
  `Icon(lucide)`、`Breadcrumb` 分隔符、`Toggle`、`Toast(delay)`、`Media`、`Divider` 等标量配置统一白名单/净化。
- `Marketplace` 副标题改为转义输出；`Raw` 的 `js_key/css_key` 误传数组不再触发 Warning。

**前端运行时（第二批加固）**
- 新增 `safeLink/safeRedirect/safeToken/safeQuery/iconClass` 五个净化入口；`XFAdmin.request()` 只接受同源地址，
  `pageDialog` / 行操作 / 缓存刷新 / 图标数据源 / 所有 `data-xf-url` 提交统一收敛到该入口。
- 表单响应 `data.url` 与 `data-xf-redirect` 仅允许同源跳转，阻断响应注入导致的外部钓鱼跳转；
  错误回填的字段选择器非法时不抛异常。
- 修复拖拽上传：请求参数由错误的 `opts.body` 改为 `opts.data`，成功时调用 `onUpload(id)` 已注册回调（此前调用注册函数本身，业务回调永远不触发）。
- `XFAdmin::register('form')` 与 `data-xf-remote` 共用 `handleRemoteForm`，避免双 submit 监听导致重复提交；
  `data-xf-reset=""` 也能触发表单重置。
- Toast variant、单元格渲染器 variant/color/icon 全部走白名单；图标选择器使用安全选择器，非法配置返回 `null` 而非抛错中断。
- `fetch` 调用收敛到 `XFAdmin.request()` 与语言包加载两处，其余配置 URL 均经过协议/同源校验。

- `DataTable`：操作列自动右固定 `auto_fix_actions` 默认开启；操作列探测覆盖 key/label/中英文标题/renderer 四种形态，
  显式 `fixed_columns` 声明优先；列宽测量优先取 DataTables API 列数，回退 thead 首行并跳过 colspan 分组/详情行；
  自定义搜索按钮改为 `type=submit`，消除单字段回车双请求。
- `xfadmin.js`：ECharts 主题重建/resize/destroy 统一以 `__xfEchartsMeta.inst` 为真相源；
  `destroy.dt` 监听改用 `{once:true}` 并无条件清理 sticky；Toast variant 白名单修正浅色关闭按钮；
  hover 全面改为事件委托，补齐暗色模式固定列 hover/条纹高亮规则。
- `Component` 新增 `arrayOpt()` / `scalarOpt()` 安全读取助手，Select/Check/Icon/UserProfile/ComingSoon/Toast 等
  对误传标量或数组不再触发 PHP Warning；`UserProfile` 空头像复用透明 GIF，杜绝 `src=""` 破图。
- `ComingSoon` 新增 `subscribe_url`，配置后渲染真实 `POST` 订阅表单，未配置时显示禁用说明而非死控件；
  `CodeBlock` 的 `title` 与 `language` 分别输出，不再互相吞掉。

### 测试与文档

- `tests/regression.php` 的 `check()` 断言由 v1.0.3 的 177 项增至 214 项，覆盖固定列、空头像、订阅、搜索、代码块、Toast、
  ECharts、标量误传、favicon 全分支、请求白名单、上传回调与渲染器净化；`tests/audit.php` 静态审计输出由 75 项增至 76 项，
  新增 favicon 解析入口与版本一致性校验。`bash tests/run-all.sh` 全绿。
- `.ai/rules/` 的版本基线、配置默认值、组件参数表同步到 1.0.4；组件参考、配置指南、页面布局文档同步 favicon 语义。

---

## 2026-11-24 v1.0.3 DataTable 冻列/搜索/渲染器全面增强 + 文档纠错

### 版本号统一为 1.0.3（与 git tag v1.0.3 对齐）

- `config/xfadmin.php` / `XfAdmin::VERSION` 两处同步为 `1.0.3`；`composer.json` 按规范**不写 version 字段**
  （版本由两处常量管理，避免与 composer 注入冲突）。
- 组件数描述按源码实测修正为 **225 个组件类 / 237 个注册别名**（12 个别名指向同一类的重复别名），
  README / composer.json 描述 / package-overview / component-index / component-reference 全部同步；
  `tools/gen_component_docs.php` 的 `$GROUPS` 补齐 `adminBehaviors` / `adminThemeHead` / `rowActions` 三项。
- 新增 `.ai/rules/` AI 规则体系（11 个文件），供进入本包的 AI 快速掌握函数/组件/配置/接口/页面/模板/规范/结构；
  `.gitignore` 增补 `!.ai/` / `!.ai/**` 例外，确保规则目录纳入版本管理。

### DataTable 增强

- **`fixed_columns` 支持冻结任意中间列**：新增 `indexes`（精确列索引 + 方向）与 `fields`（按数据字段名）两种写法，
  与历史 `left`/`right` 连续规则可组合；前端 sticky 偏移按左右两侧分别累计列宽计算；`PHP normalizeFixedColumns()` 归一化。
- **自定义搜索表单真实渲染**：`show_custom_search=true` 时按可搜索列自动生成可折叠 `.custom-datatable-search` 面板，
  新增 `search_fields` 参数支持 text/select/date/daterange 等字段；前端采集 `[data-xf-search]` 追加查询参数重载或本地列搜索；
  修复此前「只插入隐藏空占位、无渲染点」的缺陷。
- **渲染器白名单双向对齐**：`RENDER_SHORTCUTS` 补齐 `avatarStack`/`money`/`ip`/`filesize`/`select` 等前端已有渲染器；
  前端补 `avatarStack` 别名（等价 `avatarGroup`），消除「白名单有、前端无实现」的静默回退。
- **操作列自动右固定（`auto_fix_actions`，默认 true）**：所有含操作列的表格统一把操作列精确固定到最右侧、始终可见。
  新增 `detectActionColumnIndexes()` 探测 4 种操作列形态（key / label 中英文 / actions 数组 / render 类型），
  基于含辅助列的最终列定义**精确定位索引**，不再假定「最后一列是操作列」；显式 `fixed_columns` 声明优先、绝不覆盖；
  `fixed_columns=false` / `auto_fix_actions=false` / `scroll_x=false` 可关闭。修复此前「纯 `key=actions` 无 `actions` 数组的列
  （Article/Spider/Log 等）无法被识别、操作列不在末位时冻结错位」的缺陷。
- **文档纠错**：修正 `row_url`/`enum` 已被误标「无效/缺失」的 3 处说明；补充 `fixed_columns` §2.4、§2.4.1 与自定义搜索 §8.5。

### 测试与审计补强
- `tests/regression.php` 新增 7 项：三个声明式组件（rowActions/adminBehaviors/adminThemeHead）的声明节点输出、
  配置 HEX 转义、键名净化断言；再新增 22 项覆盖「操作列自动右固定」全部形态与开关组合。
- `tests/audit.php` 新增 1 项（审计总数 50→51）：声明式组件 `data-xf-config` 统一 HEX 转义静态校验。
- 文档工具 `tools/gen_component_docs.php` 分组补齐 3 个新组件，生成后组件索引 225 条 / 别名 237 个全量覆盖。

---

## 2026-10-16 版本号固定为 1.0.2 + 空状态通用助手下沉

### 版本号统一固定为 1.0.2

- **权威版本戳对齐**：`XfAdmin::VERSION`、`config/xfadmin.php` 的 `version`、根 `composer.json` 的
  `version`、根 `README.md` 的资源版本示例，全部固定为 `1.0.2`；vendor 安装副本同步一致。
- **文档版本戳归一**：`docs` 中过时的 `2.1.0` 版本戳（当前版本声明、`XfAdmin::version()` 返回值、
  `?v=` 资源示例等共 20 处）统一回落为 `1.0.2`，消除源码 `1.0.1` 与文档 `2.1.0` 长期不一致。
- **保留项**：变更日志历史条目（如 `v2.0.0`）与第三方库/应用示例中的版本号（如 ThinkPHP 应用配置
  `version => 2.1.0`、DataTables `2.x`）属客观事实，不在本次归一范围。

### 新增空状态通用助手（门面静态方法）

- `XfAdmin::emptyHint(string $message = '暂无数据', array $options = [])`：返回内联空数据提示
  `<p class="text-muted mb-0">…</p>`，支持 `center` 居中与 `icon` 图标；`message` 经转义防 XSS。
- `XfAdmin::emptyDash()`：返回占位符 `<span class="text-muted">-</span>`（表格空单元格惯用）。
- **yoc Admin 控制器下沉**：`DashboardController` 4 处「暂无数据」、`DataController`/`LogController` 的
  `-` 占位符、`RoleController` 的「暂无菜单数据」空块，统一改用 `emptyHint()` / `emptyDash()`。

---

## 2026-10-16 命名规范化与缺失通用方法封装（v1.0.1 后续增强）

### 命名规范加强（单字母方法消除）

- **唯一单字母方法重命名**：全包唯一单字母方法 `Html::e()` / `Component::e()` 重命名为语义化
  `escape()`；保留两处 `@deprecated e()` 别名（转调 `escape()`）以兼容既有调用。
- 机械替换 `src` 内 **1633 处** `->e(` / `::e(` / `self::e(` / `Html::e(` 调用站点为 `escape()`
  （词边界正则，零误伤），全量 `php -l` 通过。
- **核心支撑层单字母局部变量语义化**：`AdminBuilder`（`$c→$cardData`、`$f→$field`、`$b→$button`、
  `$l→$link`、`$it→$item`、`$r→$row`、`$v→$value`、`$t→$type`、`static $c→$counter`）、
  `Component`（`$v→$candidate`、`$k→$property`、`$p→$normalizedPath`、`$n→$columns`）、
  `GridBuilder`（`$n→$columnCount`）、`Html`（`$i→$index`）全部改为可读命名。

### 封装缺失的通用方法

- **`Html` 新增**：`tag($tag, $attrs, $content)`（安全单标签构建，自闭合自动 `/>`、非法名回退 `span`）、
  `style(array $decls)`（数组样式→安全声明串，拦截 `;{}url(expression(<script` 注入）。
- **`AdminBuilder` 新增**：`statusBadge($status, $label)`（业务状态→语义徽章，内置
  active/disabled/pending/banned/processing 等映射）、`section($title, $body, $attrs)`（带标题卡片区块）、
  `scrollBlock($content, $maxHeight, $wrap, $fontSize)`（可滚动 `pre` 块）、
  `jsonScrollBlock($data, $maxHeight, $fontSize)`（可滚动 JSON 块，空值短路、字符串透传）。
- **`XfAdmin` 门面新增**：`errorBlock($message, $variant='danger', $icon='ti ti-alert-circle')`
  （直接返回错误提示块字符串，适合控制器 `return` 场景；`variant` 限
  danger/warning/info/success/primary/secondary，文本与图标均经 `Support\Html::escape` 转义）。

### yoc 后台控制器通用化下沉

- `Admin` 模块 Config/Menu/Log/AdminUser/Role 五个控制器共 **12 处**手写
  `'<div class="p-3 text-danger">…</div>'` 错误块，统一改为 `XfAdmin::errorBlock(...)`。
- `LogController` 的 `jsonBlock()` / `textBlock()` 私有方法下沉为委托 `AdminBuilder` 的
  `jsonScrollBlock()` / `scrollBlock()`（保留原 `max-height:320px` / `12px` / 自动换行 / 空值→`''` 视觉行为）。

### 验证

- `xfadmin/src` 全量 `php -l` 通过；vendor 副本（`/yoc/vendor/zxf/xfadmin/src`）经 `rsync --delete`
  后与源码逐字节一致（双写完成）。
- 独立 PSR-4 冒烟测试：`escape`/`tag`/`style`/`statusBadge`/`section`/`scrollBlock`/`jsonScrollBlock`/
  `errorBlock`（含 XSS 转义、非法 variant 回落、无图标/锁图标变体）全部 PASS。
- 文档同步：更新 `02-core-architecture/06-helpers.md`、`04-advanced-guide/14-builder-chain.md`
  收录上述新增方法；本变更日志补录。

---

## v1.0.1 安装健壮性修复：docs 中文路径英文化（2026-10-14）

### 安装期缺陷根因与修复

- **`composer require` 解压失败（Illegal byte sequence）**：`docs/` 下 6 个中文目录（`01-快速开始` / `02-核心架构` / `03-组件参考` / `04-进阶指南` / `05-运维` / `06-附录`）与 3 个中文文件（`00-总览.md` / `12-页面模板.md` / `00-包总览与分析.md`）在 macOS 系统 `unzip` 解压时因 UTF-8 文件名触发 `Illegal byte sequence`，导致 `Failed to extract zxf/xfadmin` 并级联产生大量错误。现已将全部中文目录/文件名英文化（保留数字前缀以维持原排序），并同步改写 24 个文件中的交叉引用（含 `docs/INDEX.md`、`docs/README.md`、`06-附录/01-component-index.md` 等）。
- **生成器同步修复**：`tools/gen_component_docs.php`（`$outDir = .../docs/03-组件参考` 及 `file_put_contents($outDir.'/00-总览.md', ...)`）与 `tools/audit_docs_coverage.php`（`glob(.../docs/03-组件参考/*.md)`）同步指向新的英文路径，避免重新生成文档时复现中文路径。
- **发布归档净化**：新增 `.gitattributes`，将 `.workbuddy/`（agent 工作区记忆）标记为 `export-ignore`，确保 dist 压缩包不再携带本地私有数据。
- **大小写冲突复核**：全包按完整路径做大小写不敏感冲突扫描，确认 0 处同目录冲突（此前 Composer 提示的 "identical file names with different capitalization" 为通用非致命提示，无需改动自动加载结构）。

### 代码健壮性加固

- **前端初始化容错**：`xfadmin.js` 的 `XFAdmin.scan()` 在逐组件 `try/catch` 重试基础上，进一步将后置的 `initBootstrapExtras` / `bindRemoteForms` 调用包裹独立 `try/catch`，单点失败不再中断已完成的 `[data-xf]` 初始化，也不阻断后续区块扫描。

### 验证

- 构建 dist 等价 zip 并以系统 `/usr/bin/unzip -qq` 解压：退出码 0、stderr 为空、解压产物 0 个非 ASCII 路径（此前必报 Illegal byte sequence）。
- `docs/` 内 669 条本地 Markdown 链接全部可解析（0 断链）。
- 全包 `pint --test` 257 files PASS；`tools/*.php` PHP lint 通过；`tests/run-all.sh` 全绿。

---

## v2.2.15 全包深度审计与全面修复（2026-10-14）

本轮为全包体检（216 个组件 + 核心框架 + 前端运行时 + demo），覆盖错误、异常、逻辑缺陷、
兼容性、功能失效、性能与链式操作等问题，共修复约 130 项，全部经 PHP 8.5 实测与回归验证。

### 安全修复（XSS / 注入 / CSRF）

- **`javascript:` 伪协议链接拦截**：全库约 90 处 `href` / `action` / `src` 仅经 `e()` 转义、
  未过 `safeUrl()` 的链接类选项统一补齐（Layout / UI / Form / Chart / Table / Data / Misc /
  Navigation 各组件），数据库驱动的菜单 / 列表 / 按钮不再有点击式 XSS 风险。
- **CSS 声明注入拦截**：`Skeleton.width`、`Table` 列宽、`DataTable` 表头 `minWidth/width`、
  `ChatApp.height`、`ProductDetails` 变体背景、`VideoPlayer.width` 等改走 `cssLen()` /
  `cssColor()` / `cssBackground()`，杜绝 `10px;position:fixed;inset:0` 类分号注入。
- **currency 未转义 XSS**：`Sales` / `Refunds` / `PurchasedOrders` 的货币符号输出补 `e()`。
- **属性注入**：`EcommerceDashboard` / `WidgetsDashboard` 的 `data-xf-config` 手工拼接补
  `JSON_HEX_APOS|JSON_HEX_QUOT` 并整体 `e()`；`CommandPalette` / `DropzoneUpload` 消除
  id「先 e() 后 json_encode」双重编码；`FormValidation` 的 formId 进 JS 字符串上下文改
  `json_encode()`。
- **属性名白名单**：`Html::attrs()` 新增属性名合法性校验（`data-*` / `aria-*` / `:prop` 等
  常见形态放行），非法属性名直接跳过，作为属性结构的最后一道护栏。
- **CSRF 默认值失效**：`Form` 的 `csrf` 默认值由 `[]` 改 `true`（文档承诺的默认注入 `_token`
  实际从未生效）；`Wizard` 补 CSRF 令牌注入与 `_method` 方法伪装（PUT/PATCH/DELETE）。
- **验证码可校验**：`Captcha` 的 math/image 模式题目与答案落入 session（同题复用），
  无 session 环境降级并注明；img src 过 `safeUrl()`。

### 功能失效修复（前后端契约）

- **Tinycon 角标完全失效**：`data-count/data-color/data-bg` 此前只写入 options 未输出到 DOM，
  且根元素缺 `data-xf="tinycon"` 扫描入口——两者补齐后 favicon 角标恢复。
- **DataTable `row_url` 整行跳转 100% 失效**：PHP 侧 `rowUrl` 在被整体覆盖前写入而丢失，
  且前端无消费端——PHP 移入 `$xfConfig` 初始化后，`xfadmin.js` 新增行点击处理器
  （`{field}` 占位符按行数据替换，行内链接/按钮/表单控件不拦截）。
- **Scrollspy 锚点错位**：nav 与 body 两次循环各自生成不同 uid，锚点永不匹配——改为渲染前
  一次性预处理，两循环共用同一份 id。
- **FormValidation 校验逻辑不执行**：`XFAdmin.register("formValidation", <字符串id>)` 误用
  （第二参须为函数，且前端无该 widget）——改为按表单 id 绑定的 Bootstrap 5 标准
  `needs-validation` 模式（经 `Assets::inlineJs` 输出）。
- **FormOtherPlugin 掩码/计数器不执行**：`fmMask`/`fmMaxlength` 同类误用——掩码输入改走
  标准 `data-xf="inputmask"` 契约（widget 同时支持 mask 与 alias 形态），计数器新增
  `fmMaxlength` widget（已输入/上限徽标，临近与达标分级配色）。
- **VideoPlayer width 失效**：除 `'100%'` 外全部被静默丢弃——改 `cssLen()` 后任意合法
  CSS 长度生效。
- **CommandPalette / DropzoneUpload 重复渲染**：内联 `<script>` 绕过去重机制，同一实例
  render 两次会重复绑定——统一改 `Assets::inlineJs($js, $key)`；默认 id 改 `resolveId()`
  避免同页多实例 id 冲突。
- **CodeBlock 死契约**：根元素 `data-xf="codeblock"` 无对应 widget（scan 静默跳过），
  复制功能由 `data-xf="codeCopy"` 承载——移除死标记。

### 运行时错误 / 健壮性

- **ThinkPHP `xfadmin()` 助手致命错误**：返回类型 `Component` 未导入（解析到
  `ThinkPHP\Component` 不存在）——补 `use` 导入，助手可正常调用。
- **DataTable `show_detail` 传闭包致命 Error**：`(string) Closure` 强转崩溃——判断顺序
  重排（布尔/字符串优先，闭包转 `'true'`）。
- **Testimonial 标量项 TypeError**：`card(array $t)` 调用处补 `(array)` 强转。
- **TablesCustom 列错位**：表体按行数据全部字段输出、不按 columns 映射——改为按列定义
  一一对应取格。
- **AuthPage 错误提示被吞**：`formErrorsAlert()` 循环内字段判断与当前消息无关，存在任一
  字段错误即跳过全部提示——改为按错误包键遍历（`getBag()`+`keys()`），仅跳过字段级错误。
- **Topbar/TopNav 关联键 languages**：`$languages[0]` 未定义告警——改 `array_values()[0]`；
  Topbar 语言旗标图片补 `img()` 解析（此前输出相对 URL 破图）。
- **Captcha math 模式 session 复用**、**ComingSoon 非法 deadline**、**AccountSettingsPanel
  字符串 tabs**、**DatePicker 闭包插槽**、**FormElements 非字符串 content 静默丢弃**、
  **FormLayout selected 比较用转义后值失配**、**Upload 空值边界**、**QuantityStepper id
  未使用**、**Check 复选框组 name 不补 `[]`**、**Pagination 负 window**、**Rating/Skeleton
  lines 无上界**、**UserProfile 占位 GIF 致分支死代码**、**SettingsCenter 双重转义**、
  **ApiKeys 短 key 掩码反转**、**进度条/列宽未 clamp**、**多处 author/avatar 键未定义
  告警**等边界问题逐一修复。

### 性能与一致性

- **DataTable `columns()` 重复归一化**：单次渲染调用 3+ 次——改为一次计算多处复用。
- **DiyLayoutPage 重复 `catalog()`**：整页构建两遍 200+ 组件 schema——复用单次结果。
- **FormElements colClass 移出循环**；**DataSet 分页口径对齐**（`length<=0` 时数组管线与
  查询构造器管线一致按单页上限兜底）；文档移除未实现的 `columns_map` 选项说明。
- **Assets::url() 归一化边界**：仅当路径以资源基址开头时截断，避免
  `images/zxf/xfadmin/logo.png` 类合法路径被误截。
- **XfAdmin::img() 与 Component::img() 行为对齐**：静态方法此前不放行协议相对 URL
  （`//cdn/...` 被拼坏），现已一致。
- **组件注册表 `lockScreen` 重复键**：AuthPage/LockScreen 两条映射互相覆盖——收敛为专用
  `LockScreen` 组件（auth 语义页经 `authPage(['type'=>'lock-screen'])` 使用），
  `AUTH_TYPE_ALIASES` 常量移至类顶部并移除失效的 lockScreen 注入。
- **版本号对齐**：`XfAdmin::VERSION` / config `version` / demo / 前端 `XFAdmin.version`
  统一为 `2.2.14`+（README 计数同步为 216 组件 / 228 注册别名）。
- **composer.json**：声明 `ext-mbstring` 硬依赖（`mb_substr`/`mb_strtolower` 等在多处使用，
  裸库环境无 mbstring 会致命）。

### 枚举白名单统一（约 60 处）

Button/Alert/Badge/Callout/Divider/Ribbon/Rating/ListGroup/Tabs/Stepper/SearchBox/Toggle/
CodeBlock/Icon/VideoEmbed/Spinner/AvatarGroup/Popover/Tooltip 及 Data/Misc/Grid 各组件的
variant/size/placement/status/theme/language/color 等枚举值统一走 `enum()` 白名单或格式
校验，非法值回退默认，与既有契约一致。

### 前后端契约反向校验闭环（注册点 ↔ 消费端双向对齐）

- **校验体系升级**：契约检查从「注册点必有 `data-xf`」单向扩展为双向——`data-xf` 必有消费端。
  消费端识别覆盖三种形态：静态 JS `XFAdmin.register` / `XF.register`（diy）、PHP `inlineJs`
  动态注册（pw-toggle / pw-strength / leaflet-map / tinycon / idle-timer / diff / comment-form）、
  `querySelector('[data-xf=...]')` 直接消费（gallery-search / twoFactor）。
- **LoadingButton 点击无响应（功能失效）**：`data-xf="loading-btn"` 无任何消费端，spinner DOM
  与禁用逻辑从未执行——`xfadmin.js` 新增 `loading-btn` widget（driver=ladda 时优先 Ladda，
  缺失自动降级内置 spinner；`XFAdmin.get(el)` 返回 `{start, stop}` 句柄；`restoreMs` 支持自动恢复）。
- **QuantityStepper 加减无响应（功能失效）**：`data-xf="qtyStepper"` 无消费端——新增
  `qtyStepper` widget（± 按 step 调整、min/max clamp、输入过滤非法字符、变更派发 `input` 事件）。
- **InvoicePrintButton 打印失效（功能失效）**：`data-xf="print"` 无消费端——新增 `print` widget
  （默认整页打印；`target` 选择器存在时复制页面样式进隐藏 iframe 仅打印目标区域，打印完自动清理）；
  PHP 侧 `target` 增加选择器字符白名单，非法值退回整页打印。
- **空数据保护确认**：Toolbar / Orders / Roles / Companies / Sitemap 等组件无数据时输出空字符串
  为设计行为（避免空壳卡片），已用带数据渲染逐组验证非空，排除组件损坏可能。

### 验证

- `php -l` 全部 231 个文件通过；`node --check` 前端 JS 通过。
- `tests/run-all.sh` 全绿（PHP 语法 / JS 语法 / 静态审计 50 项 / 冒烟 / 回归）。
- 新增全组件默认渲染验证（228 注册项零致命错误）与前后端 widget 契约双向校验
  （注册点必有 `data-xf`，`data-xf` 必有已注册 widget）——本机脚本执行通过。
- demo 全路由（home/widgets/tables/forms/charts/apps/topnav/landing/login/auth/diy）
  HTTP 200，资源自托管与路径穿越防护实测正常。
- 数据驱动渲染专项：51 个组件 items 数据路径 + XSS 断言（`javascript:` / `position:fixed` /
  `<script>` / 事件处理器注入均未泄漏）全部通过。

### 补充完善（v2.2.15 收尾：文档对齐 / 可访问性 / 全包 Pint 格式化）

- **文档对齐**：`docs/03-component-reference/*.md` 共 215 处「（N 行）」标注按 `src/` 实际行数批量修正；`docs/04-advanced-guide/06-javascript-api.md` 补齐全部 64 个 widget 说明（静态 53 + inlineJs 动态 11）；`demo/pages/widgets.php`、`forms.php` 新增 `loadingButton` / `quantityStepper` / `invoicePrintButton` 三个新组件示例。
- **LoadingButton 增强**：新增 `restore_ms`（自动恢复毫秒数）选项并透传额外 HTML 属性（`data-xf-config` 输出 `restoreMs`，JS 端已支持），支撑「加载后自动恢复」场景。
- **可访问性（a11y）修复**：Topbar（菜单 / 搜索 / 设置 / 全屏 / 主题 / 语言 / 通知 / 消息 8 处）、Customizer（关闭）、EmailApp（筛选 / 星标 / 行操作）、Outlook（行操作）、InvoiceCreate（删除明细行）、PinBoard（移除便利贴）、Customers（更多操作）共 9 个文件的纯图标按钮补 `aria-label` + `type="button"`，消除屏幕阅读器无法识别的图标按钮。
- **全包 Pint 格式化**：使用 `/Users/aha/www/yoc/vendor/bin/pint` 对 `src/` `demo/` `config/` `tools/` `tests/` 共 246 个 PHP 文件统一 Laravel 风格格式化（仅重排空白，不改变逻辑）。
- **回归测试正则容错**：因 `demo/index.php` 经 Pint 格式化后 `require __DIR__.'/pages/...'`（去除拼接符空格），原回归测试对该空格强依赖的正则失配；已改为对空白容错（`#require __DIR__\s*\.\s*'(/pages/[^']+)'#`），未改动测试逻辑、不掩盖真实回归。
- **最终回归**：全量 `php -l` 通过；`tests/run-all.sh` ALL GREEN；数据驱动渲染 51/51、前后端契约双向校验、空数据组件抽查全部 PASS，整包现为统一 Pint 格式且测试全绿状态。

### 第三轮补充审计（v2.2.15 持续打磨：运行时告警巡检 / 防御性加固 / Toast 契约闭环）

- **运行时告警巡检（新方法论）**：将 `E_WARNING`/`E_NOTICE`（含 `Undefined array key`）升级为异常遍历全部组件。216 组件默认渲染 **0 告警**；items 类组件「误用形态」（关联数组误当列表、元素为标量、缺键）专项巡检，发现并修复 3 处真实缺陷：
  - `Form\Check`：`options` 元素为非法嵌套数组时 `(string)$v` 触发 *Array to string conversion* → 加固为 `is_scalar($v) ? (string)$v : ''` 安全降级。
  - `Navigation\Menu`：`items` 元素非数组时 `isActive(array $item)` 抛 `TypeError` → 循环体补 `if (!is_array($item)) continue;`，递归 `children` 同步补 `is_array($child)` 守卫。
  - `Data\AccountSettings`：`tabs` 误传关联数组时键名变 string 导致 `renderDefaultTab(int $idx, ...)` `TypeError` → 两处 tabs 循环补 `if (!is_int($i) || !is_array($tab)) continue;`。
  - 修复后两类误用形态巡检均 **0 问题**。
- **Toast 契约半失效缺口闭环（扩展）**：`UI\Toast` 此前仅渲染静态 `.toast` DOM 却不注册 `data-xf`，而 Bootstrap 5 Toast 不自动初始化，关闭按钮（`data-bs-dismiss="toast"`）与自动消失（`data-bs-autohide`/`data-bs-delay`）均依赖 JS 接管。修复：组件补 `data-xf="toast"`，`xfadmin.js` 新增 `toast` widget（`new bootstrap.Toast(el)` + `hidden.bs.toast` 自移除），与既有动态 API `XFAdmin.toast()` 互补。契约反向校验 65 注册点 + 5 直接消费 **ALL data-xf HAVE CONSUMERS**。
- **兼容性专项确认**：PHP 8.4「隐式可空参数」弃用（`Type $x = null` 未标 `?Type`）扫描 **0 处**；包内未使用 `Reflection*::setAccessible()`（PHP 8.5 弃用）；无超全局未兜底、无已弃用 API —— 包在 PHP 8.2–8.5 兼容性完整。
- **demo 扩展**：`demo/pages/widgets.php` 新增 Toast 示例（动态触发按钮 + 服务端静态 Toast），可视化验证本轮扩展。
- **验证**：`tests/run-all.sh` ALL GREEN；`data_render` 51/51；契约双向校验全过；误用形态巡检 0 问题；`pint --test` 257 files PASS（全包统一格式）。

## v2.2.14 DIY 可视化布局器：预览关闭按钮修复与体验优化（2026-09-17）

- **修复预览浮层关闭按钮在窄屏被裁切**：预览栏原为单行 `flex` 且不换行，设备切换 + 宽度输入 + 关闭按钮总宽超出视口时，关闭按钮被挤出屏幕右侧，用户无法返回舞台。改为 `flex-wrap: wrap`，并让关闭按钮 `flex: 0 0 auto; margin-left: auto` 始终贴右、换行后也可见；按钮文案改为「← 退出预览」（带返回箭头图标），按 **Esc** 亦可关闭。
- **预览浮层观感增强**：平板 / 手机预览画布增加设备级边框与圆角、加强阴影，更贴近真实设备；桌面预览保持铺满。
- **图表 / 地图占位说明**：编辑态舞台内图表 / 地图以静态占位呈现（标注「预览中查看真实渲染效果」），预览浮层 / 导出页按真实配置渲染，避免异步渲染节点被重渲染替换导致「永不显示」。
- **文档**：扩展 `diyLayoutPage` 组件章节，补充核心能力表、预览关闭 / Esc 返回、图表占位行为、示例布局与最新渲染骨架说明。

## v2.2.13 安全加固 / 前端缺陷修复 / 工具条接线 / 静态审计体系（2026-09-07）

本轮为全包体检，覆盖 216 个组件 + `xfadmin.js` / `xfadmin.css`，修复真实缺陷并新增可复跑的审计防线。

### 安全修复（注入类）

- **新增 CSS 值安全助手**（`Component` 基类）：`cssLen()` / `cssRatio()` / `cssColor()` / `cssBackground()` / `gridCol()`。
  `Html::e()` 不转义 `;` `:` `(` `)`，仅靠它无法阻止在 `style="..."` 里追加声明（点击劫持/覆盖层）。
  已接入 `ChatBox.height`、`Scrollspy.height`、`Carousel.height`、`Gallery.ratio`、`ProfilePage.cover`。
- **新增 `Component::text()`**：「可传组件实例、但传字符串必须转义」的槽位渲染，用于
  `Footer.text`、`Page.page_title`（字符串形态）、`Offcanvas.title`、`Collapse.trigger`、
  `LockScreen.copyright`、`SearchResults.pagination`、`ReportPage.filters/table`、`DashboardGrid.bottom`。
- **栅格断点白名单**：`StatCard.width` / `FileManager.cols` 的数组**键名**此前直接拼进 `class`，
  可注入 `x" onload=...`；现统一走 `ENUM_BREAKPOINT`。`ProductsGrid.columns` / `Marketplace.columns` 列数夹紧 1~6
  （顺带修正 `Marketplace` 的 `row-col-1` → `row-cols-1` 笔误）。
- **属性/文本转义补齐**：`AuthPage` 的 `class` 与 `buttons[].type/variant`、`brand.logo`；
  `NotificationCenter` / `I18n` 修正「先 `e()` 后拼 URL」导致查询串 `&` 被实体化的功能缺陷；
  `FieldWrapper.help`、`Layout\EmptyState.text`、`ProjectActivity.desc`、`ProductCard.price/old_price`、
  `ProductsGrid`/`Marketplace` 的 `currency` 由 `raw()` 改为转义；
  `Pagination.size`、`UI\EmptyState.size` 走 `enum()` 白名单。

### 健壮性修复（PHP 致命错误）

- `FormElements`：`cols=0` 时 `12 / min(0,4)` 触发 `DivisionByZeroError` → `max(1, ...)` 兜底。
- `CommandPalette`：`commands` 混入标量项时 `$c['label']` 触发 TypeError → 标量容错（与 Wizard/Tabs/Dropdown 一致）。
- `StatMiniSparkline`：传 `delta` 时涨跌箭头覆盖用户配置的 `icon` → 改用独立变量。

### 前端修复（`resources/assets/js/xfadmin.js`）

- **看板持久化此前完全失效**：`XFAdmin.request(url, payload, {method})` 签名错误（第二参才是 opts），
  且回调里 `card` 未定义被 `catch` 静默吞掉 → 改为 `request(url, {method:'PATCH', data})` 并透传卡片节点。
- **全站打印白屏**：`@media print { body * {visibility:hidden} }` 在无 `.xf-invoice-print-area` 的页面会让
  Ctrl+P 得到完全空白 → 作用域限定为 `body.xf-printing`（由打印按钮添加、`afterprint` 移除）；
  同时修复打印按钮读的是 PHP 从未输出的 `data-target`（实际在 `data-xf-config.target`）。
- **XSS 汇点**：`countdown` 的 `expired` 文案、`timeline` 节点的 `btn.textContent`、`promptFields` 的
  `label`/`placeholder` 进 `innerHTML` 前统一 `escapeHtml()`。
- **`countdown` 定时器泄漏**：目标时间非法时仍每秒重写 DOM → 非法时不再注册定时器。
- **弹窗 backdrop 残留**：`dialog`/`formDialog`/`pageDialog` 直接 `el.remove()` 不触发 `hidden.bs.modal`，
  `.modal-backdrop` 与 `body.modal-open` 永久残留 → 新增 `XFAdmin.disposeModal(id)` 统一 dispose + 清理遮罩。
- **`scan()` 增量初始化不完整**：只调 `bindRemoteForms`，AJAX 注入内容的 tooltip/popover/表单校验失效 → 补 `initBootstrapExtras(root)`。
- **初始化失败不再重试**：`__xfInited` 在 try 前置位，插件 JS 未就绪时组件永久空白 → 改为成功后置位。
- **行分组不再强依赖 jQuery**：`drawCallback` 里裸调 `global.jQuery(...)`，DataTables 2 无 jQuery 时每次绘制抛错 → 原生 `insertAdjacentHTML` 优先。
- `popoverConfirm` 的 document 捕获监听只在「点卡片外」解绑 → 移入 `clean()` 统一解绑。
- `apexchart` 深拷贝补 try/catch；`initCaptcha` 选择器属性改用 `CSS.escape`。
- **preloader 兜底前置**：`#preloader` 是不透明全屏遮罩，其隐藏逻辑原在文件末尾，前面任一顶层异常即导致整页不可用 → 提到文件最前面独立 IIFE；`z-index` 由 99999 降到 1090。

### 新增能力

- **列表工具条接线**：`DataTableToolbar` 的 `dt-search` / `dt-filter` / `dt-pagesize` / `dt-views`
  此前在 JS 侧完全没有实现（死属性）→ 新增四个 widget：搜索防抖重绘、列筛选（`data-field`）、
  `page.len()`、视图切换（同步 active 并派发 `xf.dtview.change`）。新增 `table` / `filterField` 选项。
- **组件销毁钩子**：`XFAdmin.register(name, initFn, destroyFn)` 支持第三参；
  新增 `XFAdmin.destroy(el)` 与 `XFAdmin.destroyWithin(root)`（`countdown`/`countup`/`backtotop` 已提供 destroy），
  AJAX 替换内容前可显式清理定时器与全局监听；`DataTable` 在 `destroy.dt` 时反注册 ResizeObserver。
- `.select2-dropdown` z-index 由 1060 降到 1049（低于 Bootstrap 模态框 1055，原会穿越遮罩）。
- 删除 `xfadmin.css` 中重复的 `.auth-split-*` 定义（两份暗色兜底色不一致）与对 Bootstrap `.min-vh-100` 的无意义重定义。

### 质量基建

- 新增 `tests/audit.php`：四道防线（资源完整性 / 注入模糊审计 / 健壮性 / 前端契约），零依赖离线运行。
- 新增 `tests/run-all.sh`：PHP 全量语法检查 + JS 语法检查 + audit + smoke + regression，退出码 0/1。
- 文档：`docs/security.md` 新增 CSS 值安全助手与 `text()` 说明；`docs/TESTING.md` 新增静态审计章节。

### 验证

- `bash tests/run-all.sh`：PHP 语法 228 文件 PASS、JS 语法 PASS、审计 46 项 PASS、smoke / regression 全 PASS。

---

## v2.2.12 AuthPage 输入框背景色对齐模板 + 背景图模糊 + 侧栏官方文案（2026-08-17）

### 修复
- **输入框背景色对齐 `auth-split-sign-in.html`**：`xfadmin.css` 亮色模式 `--ins-light-rgb` 由 `208, 208, 208 !important` 改为模板编译值 `238, 242, 247 !important`（`#eef2f7`）。此前 `.bg-light` 输入框背景解析为 `rgba(208,208,208,.4)` 偏灰，现与模板 `bg-light bg-opacity-40` 完全一致（`rgba(238,242,247,.4)`）。

### 新增（侧栏视觉增强）
- **背景图模糊效果**：新增规则，`.auth-layout-split .card-side-img::before` 与 `.auth-layout-card .auth-card-media-bg::before` 以伪元素继承背景图并 `filter: blur(9px) saturate(1.2)` + `scale(1.06)`（毛玻璃，溢出由容器 `overflow-hidden` 裁切）；`img` 标签承载方式（`.auth-split-img` / `.auth-card-media-img`）同样模糊。文字层（`auth-overlay` / `auth-card-media-overlay`，z-index:1）保持清晰。
- **背景图半透明蒙版**：`.auth-overlay` 蒙版增强为「径向暗化 + 统一半透明深色蒙版」双层（`radial-gradient(...) + rgba(10,18,36,.28)`），背景图呈半透明压暗效果，白字更清晰。
- **`.auth-side-content` 毛玻璃面板**：背景由纯色改为渐变半透明深底，`backdrop-filter` 增强为 `blur(14px) saturate(1.4)`，边框提亮、新增顶部高光内阴影与加深外阴影。
- **侧栏官方文案**：`sideTitle` / `sideText` / `sideList` 默认值改为正式官方的「企业级后台管理平台」文案（覆盖业务运营、流程审批与数据分析等核心场景）；`demo/pages/auth.php` 同步更新。调用方未传时侧栏自动展示官方文案，可按需覆盖。

### 兼容性
- `AuthPage` 全部 API 与 HTML 结构不变，仅默认文案与 CSS 调整；`sideTitle`/`sideText`/`sideList` 显式传值仍完全覆盖默认文案。

### 验证
- 包内 `tests/smoke.php` + `tests/regression.php` 全 PASS。
- split / card 布局渲染确认：背景 div（`card-side-img`）、遮罩（`auth-overlay`）、玻璃面板（`auth-side-content`）与官方文案均已输出；CSS 中 `238, 242, 247` 生效、`208, 208, 208` 无样式残留（仅注释说明）；模糊规则已加载。
- 已 `rsync -a --delete src/ resources/` 到 `/Users/aha/www/wsf/vendor/zxf/xfadmin/`。

---

## v2.2.7 AuthPage 侧栏文案排版美化（2026-08-17）

### 问题
测试反馈登录 / 注册等 auth 页面的侧栏 `.auth-side-title`、`.auth-side-text`、`.auth-side-list` 展示位置、样式、排版不合理，既不美观也不协调。

### 整改内容
- **统一玻璃拟态容器**：原标题 / 文案 / 列表直接平铺在 overlay 中，无宽度限制且无分组感；现统一包入 `.auth-side-content` 容器，设置 `max-width`、半透明暗色背景 + `backdrop-filter: blur(10px)`、圆角、细边框与阴影，形成悬浮卡片效果。
- **标题加大加间距**：`font-size: 1.75rem`（桌面端）、`font-weight: 700`、底部间距 `.75rem`，并加 `text-shadow` 提升在复杂背景图上的可读性。
- **文案约束宽度**：`max-width` 继承容器、`line-height: 1.65`、颜色 `rgba(255,255,255,.82)`，底部间距 `1.25rem`。
- **列表项卡片化**：每项使用独立圆角底块（`rgba(255,255,255,.1)` 背景 + 细边框），图标放入 28px 圆形底块（`rgba(255,255,255,.18)`），增大图标与文字间距；语义化拆分为 `.auth-side-list-icon` / `.auth-side-list-text`。
- **位置与对齐**：内容块在 overlay 中水平居中、内部左对齐；split 大屏 `max-width: 420px`，card 右侧宣传区较窄，通过新增 `.auth-overlay-card` 收紧为 `340px`。
- **响应式**：桌面 3rem / 平板 1.5rem / 手机 1rem 的内边距梯度，标题与列表项字号自适应。

### 兼容性
- `sideTitle` / `sideText` / `sideList` API 不变；仅 HTML 结构新增 `.auth-side-content` 容器与 `.auth-side-list-icon` / `.auth-side-list-text`。
- 不传上述字段时仍不输出任何侧栏文案容器，与此前行为一致。

### 验证
- 包内 `tests/smoke.php` + `tests/regression.php` 全 PASS。
- split / card 布局均输出 `.auth-side-content`，card 布局额外带 `.auth-overlay-card`。
- 已 `rsync -a --delete src/ resources/` 到 `/Users/aha/www/wsf/vendor/zxf/xfadmin/`，wsf `/admin/login`、`/admin/register` 渲染出新结构。

---

## v2.2.8 AuthPage 侧栏文案居中展示 + 毛玻璃特效增强（2026-08-17）

### 调整
- **水平垂直居中**：split / card 两处 overlay 由 `d-flex align-items-end justify-content-center`（底部居中）改为 `d-flex align-items-center justify-content-center`，`.auth-side-title` / `.auth-side-text` / `.auth-side-list` 整体在 `.card-side-img` 元素内水平、垂直双向居中展示。
- **毛玻璃特效增强**：`.auth-side-content` 背景改为半透明深蓝底（`rgba(15,23,42,.26)`），`backdrop-filter: blur(16px) saturate(150%)`，边框加亮（`rgba(255,255,255,.22)`，顶部高光 `.38`），内阴影高光 + 外投影，玻璃质感更明显。
- **暗角协调**：`.auth-overlay` 由「顶部透明底部暗」的线性渐变改为均匀径向暗化（`radial-gradient(120% 100% at 50% 50%, rgba(0,0,0,.16) → .42)`），与居中排版协调，保证卡片四周图片可读性。

### 兼容性
- `sideTitle` / `sideText` / `sideList` API 与 HTML 结构均不变，仅 overlay 的 flex 对齐类与 CSS 样式调整。

### 验证
- 包内 `tests/smoke.php` + `tests/regression.php` 全 PASS。
- split / card 布局均输出 `align-items-center`；wsf `/admin/login`、`/admin/register` 渲染确认居中类生效。
- 已 `rsync -a --delete src/ resources/` 到 `/Users/aha/www/wsf/vendor/zxf/xfadmin/`。

---

## v2.2.10 AuthPage 表单直角化 + 输入框统一 .bg-light 背景（2026-08-17）

### 调整
- **取消所有圆角表单**：`xfadmin.css` 新增「auth 表单直角化」规则，`.auth-box` 内全部输入控件（`form-control` / `form-select` / `input-group-text` / `.btn`）`border-radius: 0 !important`，覆盖 Bootstrap `.input-group` 相邻元素衔接圆角，三种布局（base / card / split）输入框、图标、按钮全部直角风格。
- **输入框背景统一 .bg-light**：对齐后台模板 `auth-split-sign-in.html` 的 `form-control py-2 px-3 bg-light bg-opacity-40 border-light`。`field()` / `passwordInput()` / `pinCodeGroup()` / `new-pass` 邮箱禁用框的输入框样式由「仅 card/split 加浅底」改为**无条件**附加 `bg-light bg-opacity-40 border-light`，base 布局输入框同样获得浅底背景。`$withBg` 参数仅保留控制 input-group 图标的职责。

### 兼容性
- `field` / `password` / `pinCode` / `formNewPass` API 与表单 HTML 结构不变，仅输入框 class 与 CSS 调整。

### 验证
- 包内 `tests/smoke.php` + `tests/regression.php` 全 PASS。
- base / card / split 三种布局输入框均输出 `form-control form-control-lg bg-light bg-opacity-40 border-light`；CSS 直角化规则已加载。
- 已 `rsync -a --delete src/ resources/` 到 `/Users/aha/www/wsf/vendor/zxf/xfadmin/`。

---

## v2.2.11 AuthPage 表单完全对齐后台模板 auth-split-sign-in.html（2026-08-17）

### 调整（逐项对齐模板输入框 `form-control py-2 px-3 bg-light bg-opacity-40 border-light`）
- **元素高度**：`field()` / `passwordInput()` / `new-pass` 邮箱禁用框由 `form-control-lg`（大号高输入框）改为普通 `form-control py-2 px-3`（模板同款高度与内边距）。
- **背景色**：保持并统一 `bg-light bg-opacity-40 border-light`（模板同款半透明浅底 + 浅色边框）。
- **圆角恢复**：移除上一轮「auth 表单直角化」CSS（`border-radius: 0 !important`）。模板输入框为 Bootstrap 默认圆角，完全参照模板即恢复默认圆角；`input-group` 图标衔接圆角同样由 Bootstrap 默认规则处理。
- **复选框**：注册协议勾选由 `form-check-input` 对齐模板为 `form-check-input form-check-input-light fs-14`。
- **提交按钮**：`fw-semibold` → `fw-bold`，对齐模板 sign-in 的 `btn btn-primary fw-bold py-2`（配合既有 `d-grid` 全宽布局）。
- 保留：`$withBg` 仅控制 card/split 的 input-group 图标；PIN 分格框保持 `form-control form-control-lg text-center fs-3`（对齐模板 auth-split-login-pin.html，CSS 已定 `height:3rem`）。

### 兼容性
- `field` / `password` / `pinCode` / `formNewPass` / `buttons` API 与 HTML 结构不变，仅输入框 class 与 CSS 调整。

### 验证
- 包内 `tests/smoke.php` + `tests/regression.php` 全 PASS。
- base / card / split 三种布局输入框均输出 `form-control py-2 px-3 bg-light bg-opacity-40 border-light`（与模板一致）；按钮输出 `btn btn-primary fw-bold py-2 w-100`；直角化规则已移除。
- 已 `rsync -a --delete src/ resources/` 到 `/Users/aha/www/wsf/vendor/zxf/xfadmin/`。

---

## v2.2.9 AuthPage 侧栏文案整体半透明面板 + 背景暗角（2026-08-17）

### 调整
- **统一半透明面板**：`.auth-side-title` / `.auth-side-text` / `.auth-side-list` 三个元素统一承载于 `.auth-side-content` 容器内，面板使用整体半透明深蓝底（`rgba(13,20,38,.42)`）+ `backdrop-filter: blur(10px)` + 细边框 + 大圆角 + 深投影，形成整体半透明面板而非独立卡片。
- **列表项融入面板**：`.auth-side-list li` 移除各自的背景底块 / 边框 / 圆角（仅保留图标圆形底块），列表项与标题、文案同属一个面板，观感统一。
- **`.card-side-img` 整体效果**：新增 `::after` 边缘暗角（vignette，`radial-gradient` 中心透明 → 边缘 `rgba(0,0,0,.3)`，`pointer-events: none`，`z-index: 0` 位于 overlay 之下不影响文字），让居中的半透明面板自然突出。
- **暗化平衡**：`.auth-overlay` 径向暗化强度由 `.16→.42` 调为 `.12→.34`，避免与 vignette 叠加后边缘过暗。

### 兼容性
- `sideTitle` / `sideText` / `sideList` API 与 HTML 结构不变；`.auth-side-content` 容器及类名均保持。

### 验证
- 包内 `tests/smoke.php` + `tests/regression.php` 全 PASS。
- split / card 布局均渲染 `.auth-side-content` 包裹三元素结构；CSS 中 `.card-side-img::after` 与半透明面板样式已生效。
- 已 `rsync -a --delete src/ resources/` 到 `/Users/aha/www/wsf/vendor/zxf/xfadmin/`。

---

## v2.2.6 AuthPage 侧栏背景图默认化 + 可自定义背景设置（2026-08-17）

### 背景图默认化（对齐后台模板 auth-split-* / auth-card-*）
- 此前 `sideImage` 默认 `null`，未传时 `.card-side-img` 无背景图（回退纯色渐变），与 INSPINIA `auth-split-sign-in.html` / `auth-split-sign-up.html` 等页（恒有 `assets/images/auth.jpg` 背景图）不一致。
- 现默认值为包内 `images/auth.jpg`（与模板同名图）：登录 / 注册等 auth 页不传 `sideImage` 也自动带背景图；传 `''` / `false` / `null` 可显式关闭，回退 `sideVariant` 纯色渐变。

### 新增侧栏背景设置（组件内自定义传入）
| 配置 | 说明 | 默认 |
|------|------|------|
| `sideImage` | 背景图地址（http(s):/data:/包内 images/ 相对路径） | `auth.jpg` |
| `sideImageAlt` | 背景图 alt（无障碍） | `''` |
| `sideImageSize` | CSS `background-size`（cover/contain/100% 100%…） | `cover` |
| `sideImagePosition` | CSS `background-position`（center/top left…） | `center` |
| `sideOverlay` | 是否叠加底部渐变遮罩（保证白字可读）；`false` 时输出 `auth-overlay-plain` 无暗角 | `true` |

### split / card 布局标记进一步对齐模板
- **split**：左侧由 `col`（带类）改为模板同款「外层 `col` + 内层 `h-100 position-relative card-side-img rounded-0 overflow-hidden`」两段式；背景样式内联输出 `background-image` + `background-size` + `background-position`；右侧 `col-xl-auto` 修正为模板一致的 `col-md-auto`。
- **card**：右侧宣传图由 `<img>` 标签改为模板同款 `card-side-img` + `background-image`（新增 `.auth-card-media-bg` 承载层），`sideImageSize` / `sideImagePosition` 同样生效；叠加层改为与模板一致的 `p-4 card-img-overlay rounded-4 rounded-start-0 auth-overlay d-flex align-items-end justify-content-center`。
- CSS：合并重复的 `.card-side-img` 定义；补充 `.auth-split-media--primary/info/success/warning/danger/dark` 变体类（无图回退时 `sideVariant` 真正生效）与 `.auth-overlay-plain`。

### 验证
- 拆分 / 卡片 / 关闭 / 遮罩开关 / 自定义图+尺寸+定位 / variant 注入共 6 项渲染断言全部 PASS；`/zxf/xfadmin/images/auth.jpg` 200（163KB）。
- 后续 `rsync -a --delete src/ resources/` 到 `/Users/aha/www/wsf/vendor/zxf/xfadmin/` 后 wsf 登录 / 注册页即自动带背景图。

---

## v2.2.5 Admin 退出报错修复 + Auth split 逐字段对齐后台模板 + 系统设置补全（2026-08-15）

### 问题修复
- **Admin 退出报错**：登出按钮为 `<a href="/admin/logout">`（GET 导航），但 `Routes/web.php` 的 `admin/logout` 仅注册 `post`，导致 GET 访问 405。已改为 `Route::match(['get','post'], ...)`，退出后正确重定向到登录页。
- **Auth split 布局与后台模板不一致**：原 `docSplit()` 左侧用 `<img>` + 自定义 `auth-split-img` 类、右侧用 `card-body p-4 p-md-5` + `mt-auto` 堆叠，与 INSPINIA `auth-split-*.html` 不符。重写后：
  - 左侧：`col h-100 position-relative card-side-img rounded-0 overflow-hidden` + 内联 `background-image` 整幅铺满（缺图回退纯色渐变），叠加 `card-img-overlay auth-overlay` 文案层。
  - 右侧：`col-xl-auto` + `card auth-box-form border-0 mb-0` + `card-body min-vh-100 d-flex flex-column justify-content-center`，品牌居中（`mb-0 text-center`），表单落 `mt-auto text-center` 区，末尾「返回登录」链接与 `mt-auto mb-0` 版权。
  - 输入框统一 `form-control form-control-lg bg-light bg-opacity-40 border-light`；提交按钮 `btn btn-primary fw-semibold py-2`（非 `btn-lg w-100`）。
  - PIN 登录（`login-pin`）改为 6 个分格密码框 `form-control form-control-lg text-center fs-3`（对齐 `auth-split-login-pin.html`）。
  - 修复背景图 URL 双重前缀（`XfAdmin::img` 已补 `images/`，调用方传 `auth.jpg` 而非 `images/auth.jpg`）。
- **「设置新密码」误含 PIN 分格框**：`formNewPass()` 默认注入了 6 位验证码分格框，而后台 `auth-split-new-pass.html` 仅含新密码 + 确认 + 强度条 + 协议。已将 `newPassShowCode` 默认值改为 `false`（仍需时显式传 `true`）。

### 系统设置补全（wsf `SystemController::config()`）
- 对齐 `system_info.md` §11.2：系统设置 Tabs 由 6 组扩展为 **系统配置 / 安全配置 / 消息通知 / 邮件配置 / 短信配置 / 上传配置 / 缓存配置 / 接口配置 / 新增配置**。
- 新增「安全配置」Tab（密码最小长度 / 复杂度 / 登录失败锁定次数 / 会话超时 / 双因子 / 强制 HTTPS）与「消息通知」Tab（邮件 / 短信通知开关 / Webhook 地址 / 通知模板）。
- 菜单管理 DataTable 新增「新增」按钮（`create_url` 联动），完善 CRUD。

### 验证
- xfadmin `php -l`（AuthPage.php / xfadmin.js）+ `tests/smoke.php` + `tests/regression.php` 全部 PASS。
- wsf 端：6 个认证页 Playwright 真实浏览器验证全部 PASS（split 结构正确、无 pageerror / console / 破图 / 横向溢出、PIN 页 6 格、退出 GET→重定向登录）；`/admin/system/config|menus|permissions|logs|admins` 经 Console 引导渲染均 200 且无异常，config 含 4 类核心 Tab。
- 已 `rsync -a --delete` src/ 与 resources/ 到 `/Users/aha/www/wsf/vendor/zxf/xfadmin/`。

---

## v2.2.4 AuthPage 三套布局精确对齐后台模板 + 54 系统全量覆盖（2026-08-15）

### AuthPage 三套布局精确对齐 INSPINIA 后台模板
- **split 布局**（`auth-split-*`）：修正为「左整幅背景图 `auth-split-media` + 右 `col-md-auto` 自动宽表单卡片」，卡片加 `min-vh-100 d-flex flex-column` 垂直居中，品牌居中，表单落 `mt-auto` 区，与 `auth-split-sign-in.html` 等逐字段一致。
- **card 布局**（`auth-card-*`）：修正为 `card rounded-4` 内 `row g-0`，左侧 `col-lg-6 card-body` 表单 + 右侧 `col-lg-6 d-none d-lg-block card-side-img` 宣传图，与 `auth-card-sign-in.html` 等结构一致。
- **base 布局**（`auth-*`）：单卡片居中 `col-xxl-4`，品牌下方新增 `Welcome !` 标题 + 副标题 + `auth-line` 分隔线，对齐 `auth-sign-in.html`。
- 三套布局均覆盖 7 个核心语义（登录 / 注册 / 忘记密码 / 重置密码 / 设置新密码 / 锁屏 / PIN 登录），并保留 `beforeForm`/`afterForm`/`prepend`/`append`/`content`/`below`/`fields[*][before|after]` 等任意位置自定义插槽。

### 54 企业管理系统全量覆盖（wsf Admin 演示）
- `EnterpriseCatalog` 新增 27 个模块（mes/plm/qms/lims/scada/aps/dt/itsm/devops/sfa/bpc/fssc/clm/grc/esign/cc/lms/oms/cem/datamid/portal/aipass/procmall/pos/archive/tax/treasury），与既有模块合计 **62 个模块 / 113 个页面**，完整映射 `system_info.md` 全部 54 系统。
- `Routes/web.php` 新增动态兜底路由 `admin/app/{module}` 与 `admin/app/{module}/{page}` 指向 `EnterpriseController::show`，使所有新增模块自动可访问（无需逐条路由）。
- 每个模块按业务域配置 `seq/pool/enum/money/percent/progress/phone/person/switch` 等字段 DSL，状态类字段均配 `options` + `colors`。

### 验证
- xfadmin `php -l` + `tests/smoke.php` + `tests/regression.php` 全部 PASS。
- wsf 端：6 个认证页（`showLogin/showRegister/showForgot/showLock/showPin`）经 Console 引导渲染均输出 split 结构且无异常；113 个企业模块页面渲染无异常。
- 已 `rsync -a --delete` src/ 与 resources/ 到 `/Users/aha/www/wsf/vendor/zxf/xfadmin/`。

---

## v2.2.3 Admin 后台登录 / 注册验证码集成 + AuthPage 健壮性优化（2026-08-15）

### 问题修复
- **登录 / 注册页排版异常**：修复 `AuthPage` 组件与 `AuthController` 之间的契约错位。旧版控制器使用已被废弃的 `content` + `buttons` 简写，导致表单字段与提交按钮无法正确渲染；新版统一采用 `fields` + `captcha` + `submit` + `links` 当前模式，登录 / 注册 / 找回密码 / 锁屏 / PIN 登录全部排版正常。
- **`AuthPage::icon()` 图标失效**：移除对 `ti ` 前缀图标的错误短路返回，Tabler 图标（`ti ti-lock`、`ti ti-login` 等）现在正确渲染为 `<i class="..."></i>`。

### AuthPage 组件增强
- **`formSignIn()` 支持账号登录**：当 `fields['username']` 存在时优先使用账号字段，未配置时回退到默认 `email` 字段，兼容后台「账号 + 密码」场景。
- **`buttonsRow()` 提交按钮增强**：`submit` 配置同时支持 `text` / `label` 键名，并新增 `icon` 前缀图标支持。

### 后台验证码集成
- **登录 / 注册页接入 `zxf/captcha`**：提交按钮上方注入 `xf-captcha::captcha` 组件，并随表单提交 `xf_captcha_token`。
- **服务端校验**：`AuthController::login()` / `register()` 增加 `required|xfCaptcha` 校验规则；空验证码 / 错误验证码均会被拦截。
- **系统设置开关**：`Admin → 系统设置 → 基础` 新增「登录 / 注册启用验证码」开关，通过 `demo_configs` 表持久化，并与登录控制器联动（默认开启，演示环境生效）。

### 验证
- 登录 / 注册 / 找回密码 / 锁屏 / PIN 登录页 Playwright 验证：无 JS 错误、无破图、无横向溢出、提交按钮文本正确。
- 登录页空验证码提交返回 422 并被表单错误提示拦截。
- xfadmin 包内 `php -l`、`tests/smoke.php`、`tests/regression.php` 全部 PASS。
- 已同步 `rsync -a --delete` 到 `/Users/aha/www/wsf/vendor/zxf/xfadmin/`。

---

## v2.2.2 全量中文注释补全（2026-08-14）

### 注释补全
- **全量覆盖**：为 `src/` 下全部 226 个类的类 / 接口 / trait 声明、全部类方法与独立函数补齐中文 docblock 注释（含用途说明、@param 参数说明、@return 返回值说明）。
- **XfAdmin 门面**：`src/XfAdmin.php` 的 221 个 `@method` 别名声明逐行补全中文说明（如 `// 排版展示组件（对标 ui-typography.html）`），并保留既有类级详细文档与注册数组分组说明。
- **保留既有详细注释**：此前已手写详细注释的核心类（XfAdmin、Component 基类、AuthPage、DataTable、Page、各 Layout 组件等）的注释完整保留，未覆盖。

### 质量保障
- 全量 `php -l` 语法检查通过（225 组件可正常加载）。
- 自测套件全 PASS：构建 225 组件、XSS 审计 211/0/2、资源校验 0 缺失、Playwright 226 页面 0 问题。
- 已清理批量注入过程中误生成的「文件末尾游离 docblock」与临时工具脚本。

---

## v2.2.1 补齐模板页组件缺口 + 临时文件清理（2026-08-14）

### 新增组件（补齐此前未专门封装的模板页）
- **`UI\Typography`**（对标 `ui-typography.html`）：排版展示组件，内置 display/headings/text/blockquote/lists/abbr 区块，支持 `blocks` 指定区块与完全自定义扩展区块（`title`+`body`）。注册 `XfAdmin::typography()`。
- **`UI\Utilities`**（对标 `ui-utilities.html`）：Bootstrap 工具类展示组件，内置 spacing/flex/text/border/shadow/rounded/sizing/display 区块，同样支持自定义扩展区块。注册 `XfAdmin::utilities()`。
- **`Form\DatePicker`**（对标 `form-pickers.html`）：独立单日期 / 日期时间选择器，`singleDatePicker` 模式，支持 `timepicker`/`format`/`min`/`max`/`options` 与 `prepend`/`append` 扩展插槽。与既有 `DateRangePicker`（范围选择）区分职责。注册 `XfAdmin::datePicker()`。

> 注：`form-fileuploads.html` 的拖拽上传此前已由 `UI\DropzoneUpload` 覆盖；本轮不再重复新增。

### 文档
- `gen_docs.php` 刷新 `components-reference.md`：新增 typography / utilities / datePicker 三个条目（当前 214 类 / 225 别名）。
- `template-coverage.md` 已覆盖上述页（ui-typography / ui-utilities / form-pickers）。

### 验证
- 新组件渲染冒烟：Typography / Utilities / DatePicker 均正常输出 HTML（含 grid 容器、card、data-xf-config）。
- `XfAdmin::typography()/utilities()/datePicker()` 可实例化。

---

## v2.2.0 后台模板全量封装（auth 整页引擎 + 扩展插槽 + 234 页对照）（2026-08-14）

### 认证页整页引擎（AuthPage 重构）
- 原 `AuthPage` 仅支持 3 种布局，无法覆盖 INSPINIA `auth-*` 全部 27 个模板页。重构为完整认证页引擎：
  - **9 种语义 `type`**：`sign-in` / `sign-up` / `reset-pass` / `new-pass` / `two-factor` / `lock-screen` / `delete-account` / `success-mail` / `login-pin`，每种内置对应表单字段与文案（复刻 auth-card/sign/split 各页）。
  - **3 种布局 `layout`**：`card`（居中卡片）/ `split`（左品牌大图 + 右表单，复刻 auth-split-*）/ `basic`（纯居中）。
  - 新增 9 个便捷方法 `XfAdmin::signIn/signUp/resetPass/newPass/twoFactor/lockScreen/deleteAccount/successMail/loginPin()`，自动注入默认 `type`。
- **可扩展插槽机制**（满足「任意表单下新增按钮/协议/链接/验证码/自定义组件」）：`prepend` / `append` / `agreements`(协议勾选) / `links`(附加链接) / `actions`(额外操作按钮) / `extra`(完全自定义整块) / `captcha`(验证码组件) / `social`(社交登录) / `content` / `below` / `fields`(字段覆盖) / `redirects`(链接覆盖) / `formAttrs`(表单属性)。

### 新增 Captcha 组件（src/Components/Form/Captcha.php）
- 支持 `image`（图片验证码，默认内置 SVG 占位，真实项目用 `src` 覆盖为 `/captcha`）/ `math`（算术题）/ `slide`（滑块占位）三种模式；点击刷新图片；注册 `XfAdmin::captcha()`。

### 交互增强（resources/assets/js/xfadmin.js）
- 新增 `initPasswordStrength`：绑定 `.password-input` 到同组 `.password-bar`，实时弱/中/强三档强度条（复刻 sign-up 密码强度提示）。
- 新增 `initCaptcha`：图片验证码点击刷新 + 滑块占位交互。

### 模板对照文档（docs/template-coverage.md）
- 逐页对照 INSPINIA 后台模板 **234 个 HTML 页面** 与扩展包封装归属，按 17 类分组，证明**每个模板页都已封装为对应组件或模板变体，无一遗漏**。auth 系列为完整新增封装。

### 文档
- `gen_docs.php` 刷新 `components-reference.md`：authPage 条目补充 9 别名 + 全部插槽；新增 captcha 条目。

### 清理
- 删除临时诊断脚本与日志（`/tmp/tpl_*`、`/tmp/gen_*`、`/tmp/coverage_*`、`/tmp/gaps.txt`、`/tmp/auth_*.png`、`/tmp/xf_demo.log`）；结束临时 demo 服务进程（890x 端口）。

### 验证
- 包内 `run.sh` 全套自测（build + XSS 审计 209/211 + 资源校验 0 缺失 + Playwright **223 页 0 问题**）**PASS**。
- 包内 auth 演示：9 语义 × 3 布局共 27 组合全部 200、无 fatal、无破图、无横向溢出、无 JS 错误（Playwright 截图验证）。
- wsf 回归：**AdminHttp 92/92**、**DomainOps 65/65** 全部 PASS，本次改动无回退。

---

## v2.1.1 看板/会话/商品卡视觉打磨 + 组件计数元数据同步（2026-08-13）

### 看板（Kanban）视觉打磨（resources/assets/css/xfadmin.css）
- **修复列横向滚动失效**：`.kanban-content` 原为 `flex-wrap`（列会换行），而外层 `.xf-kanban` 的 `nowrap+overflow-x` 因列并非其直接子级而失效；补 `.xf-kanban .kanban-content { flex-wrap: nowrap; overflow-x: auto }`，列真正横向滚动。
- **修复卡片过肥**：`.xf-kanban-card` 自带 padding 与内层 `.card-body` 的 1.25rem padding 叠加；改为卡片 `padding: 0` + `.xf-kanban-card .card-body { padding: .65rem .7rem }`，紧凑一致。
- **悬停左缘主色条**：`box-shadow: inset 3px 0 0 0 transparent`（默认）→ hover 变主色，无布局位移。
- **列头计数徽标**：`.xf-kanban-count` 灰底胶囊；新增按钮 hover 放大 + 旋转 90°。
- **卡片排版**：标题 `font-weight:600`、描述 `-webkit-line-clamp:2` 两行截断、头像组 24px 叠放 + 白描边 + 微阴影、进度条浅底。
- **删除重复定义**：文件末尾的「看板」兜底块与上方权威节重复（列宽/背景/卡片 padding 冲突），收敛为注释占位。

### 会话（Chat）与商品卡打磨
- `.xf-chat-session.active` 左缘主色条；`.xf-chat-avatar` 白描边；气泡统一微阴影，发出气泡改 `linear-gradient(135deg, primary, #2563eb)` 渐变。
- `.xf-product-card:hover` 增加主色边框，提升悬停反馈。

### 元数据同步
- 注册组件实测 **213**（含 3 个别名变体），README 计数 200 → 213（分类数同步微调），组件一览/文档索引同步。

### 清理
- 删除 `/tmp` 残留诊断脚本与日志（`diag_err*.mjs`、`xf_http.log`、`xfadmin_selftest_php.log`、`xfeditor_serve.log`）。

### 验证
- `run.sh` 全量自测（build + XSS 审计 + 资源校验 + Playwright 214 页）**PASS**；demo 4 页截图目检无异常。

---

## v2.1.0 领域管理动作体系 + 数据表格批量/看板增强（2026-08-13）

### 领域管理动作（业务闭环）
- 新增 `XFAdmin.prompt(opts)` 输入对话框（优先 SweetAlert2，回退原生 prompt，返回 Promise）。
- 详情操作面板 / 行操作列 / 看板卡片统一支持领域动作按钮：`data-xf-op` + `data-xf-dataset` +
  `data-xf-id` + `data-xf-prompt`（需输入）+ `data-xf-arg`（输入值字段名），提交 `{_op,dataset,id,[arg]}`。
- 表格行操作列 `actions` 元素新增 `op` / `dataset` / `prompt` / `arg` 契约；批量按钮新增 `action` 键（渲染 `data-action`）。
- `<table>` 新增 `data-xf-dataset` 属性（config 提供 `dataset` 键时输出），供前端批量提交携带。
- `bindBulk` 提交完整 payload（`{action,dataset,ids}`）；`bindXfPageLinks` 跳过卡片内领域按钮（不触发详情弹窗）。

### DataTable 领域动作后端契约
- `DataController::op` 分发扩展 18 个领域动作：`assign/claim/transfer/reply/rate/invite/inbound/outbound/
  inventory/complete/onboard/regularize/offboard/ship/refund/publish/run/pause`（含时间线留痕）。
- `DataController::bulk` 支持领域批量动作（逐行 domainOp）+ 状态 key 批量置位 + 批量删除。
- `EnterpriseData::domainOp()`：语义化字段探测（负责人/数量）+ 状态流转 + 时间线留痕，任意数据集不因缺字段报错。

### 企业演示模块能力增强（wsf 侧消费）
- 行操作列按模块语义注入领域按钮（工单：派发/认领/转派/回复/评价；审批：审批/驳回/转审；任务：认领/分派/完成；
  供应链：入库/出库/盘点；OA：审批/驳回/协办；人事：入职/转正/离职；订单：发货/退款/完成；知识库：协作/发布；
  采集：重抓；自动化：执行/暂停）+ 通用启用/停用。
- 批量栏：批量删除 + 状态流转 + 审批类批量通过/驳回 + 派发类批量分派。
- 详情操作面板按模块语义动态生成；看板卡片渲染领域快捷操作按钮。
- 表格默认 `fixed_columns => ['left'=>1,'right'=>1]` 冻结首列与操作列。

### 修复
- `Deals` 组件 `color` 结构性字段未转义（拼 class 可被属性逃逸注入）→ 白名单校验（XSS 审计 208/208 PASS）。

### 文档
- `docs/datatable-advanced.md` 补充「领域管理动作」完整契约（op/prompt/arg/dataset/action 键表 + 前端扩展点）。

---

## v2.0.0 元数据与双框架增强 + 文档体系补全（2026-08-12）

### 组件规模
- 注册组件总数达到 **200 个**（197 个独立类），覆盖布局(15)/导航(1)/栅格(2)/UI(50)/表单(20)/图表(7)/表格(4)/数据业务(81)/杂项(17)。
- 刷新所有滞后元数据：composer.json 描述、README 计数、components-reference.md 标题、config/xfadmin.php 版本号（→ 2.0.0）。

### ThinkPHP 适配增强
- `ThinkPHP\Service::register()` 新增全局助手函数 `xfadmin()`（与 Laravel 门面 `XfAdmin::` 平行：`xfadmin('card', [...])` / `xfadmin()` 返回类）。
- `ThinkPHP\PublishCommand` 新增 `--force`（`-f`）覆盖参数：已有资源时默认跳过并提示，加 `--force` 才覆盖；`copyDir` 支持按文件跳过。

### 文档体系补全
- 新增 `DEVELOPMENT.md`：组件开发完整指南（生命周期、基类方法、标准骨架、注册、转义、本地自测、文档生成、wsf 同步）。
- 新增 `THEMING.md`：主题与外观定制（后端配置 / 前端持久化 / 明暗原理 / 布局方向 / 配色方案）。
- 新增 `DATATABLES_PROTOCOL.md`：DataTables 服务端协议（标准响应 / DataSet / 紧凑协议 / 单元格渲染 / 批量 / 滚动冻结修复）。
- 新增 `DEPLOY.md`：部署与发布（Laravel/TP 安装、资源托管机制、版本管理、CI 清单）。
- 新增 `FAQ.md`：常见问题与故障排查（JS 报错 / 破图 / 下拉 / state_save / XSS / 样式冲突 / 403 / TP 资源）。
- 新增 `UPGRADE.md`：版本升级指南。

---

## 本轮：Modal 修复 + 侧边栏修复 + 全面审计（2026-08-07）

### Modal 弹窗头部工具定位修复
- **问题**：`.xf-modal-header-tools` 未显示在弹窗右上角
- **修复**：追加 `margin-left: auto; flex-shrink: 0` 推至右侧

### 侧边栏溢出白底修复
- **问题**：菜单超屏时 SimpleBar 内容容器未继承暗色背景
- **修复**：`.sidenav-menu [data-simplebar]` / `.simplebar-content-wrapper` / `.simplebar-content` 统一 `background-color: inherit`

### CSS 审计修复
- `.xf-stepper-dot` / `.card-action` 重复定义合并

### DataTable show_detail 独立列
- dt-control 箭头列独立为辅助列，不占用业务列数据

### 文档刷新
- 运行 gen_docs.php / gen_category_docs.php，覆盖全部 155 组件

---

## 上一轮：yoc_cn 生产环境对齐 + 全组件覆盖 + 穿透修复 + 文档翻新（2026-08-06）

### yoc_cn 生产环境 CSS 修复吸收

- **DataTable 选中行样式**：改用 DataTables 原生 `--dt-row-selected` / `--dt-row-selected-text` CSS 变量（替代硬编码 ins-warning-rgb），与 Select 扩展一致，固定列选中行同步覆盖。
- **确认已吸收的 yoc_cn 补丁**（全量对比结果）：
  - `--ins-light-rgb` 亮/暗双模式覆盖 ✅
  - `dtfc-fixed-start/end` 暗色背景 ✅
  - `btn-xs` / `fix-md-box` / `z-999~z-99999` 工具类 ✅
  - `pt-0`~`pt-5` 间距覆盖 ✅
  - 双表头、固定列穿透、响应式溢出等均已就绪 ✅

### 固定列穿透修复（CSS 层叠上下文）

- **根因**：`position:sticky` 的 `<td>` 与非 sticky `<td>` 在同一 `<tr>` 内按 DOM 顺序渲染，非 sticky 元素无 `position` 上下文可绘制于 sticky 元素之上。
- **修复 ①**：`div.dt-scroll-body :not(.xf-dt-sticky)` → `position:relative; z-index:0` 强制入栈
- **修复 ②**：`div.dt-scroll-body` → `isolation:isolate` 独立层叠上下文
- **修复 ③**：`.xf-dt-sticky` 改用显式 `background-color`（替代 `background` 简写），防继承意外
- **修复 ④**：暗色模式全覆盖（固定列 + 非固定列 + 隐藏表头）

### 固定列 sticky 重算修复（JS）

- **修复 ①**：监听 `init.dt`（首次数据加载完触发）替代不存在的事件 `columns-adjusted.dt`
- **修复 ②**：新增 `ResizeObserver` 监听容器尺寸变化（侧边栏折叠 / 窗口 resize 时自动重算 sticky 偏移）
- **修复 ③**：超时 30ms → 50ms 确保 DOM 沉降

### 文档翻新

- **刷新全部 9 个分类文档**（`docs/categories/*.md`）：组件别名 / 说明 / 依赖资源 / 详细文档链接
- **刷新组件详细参考**（`docs/components-reference.md`）：154 类 / 156 别名，含 defaults() 选项键 + 默认值 + 注释说明 + 链式 setter + 依赖资源
- **刷新模板文档**（`docs/templates.md`）：10 个页面模板
- **README**：组件数 136 → 156，分类表重写（布局 14 / 导航 1 / 栅格 2 / UI 46 / 表单 14 / 图表 7 / 表格 2 / 数据 53 / 杂项 15）

### wsf Admin 演示模块全覆盖

- **DemoCatalog** 新增 20 个缺失组件：`apexTree`, `apexSankey`, `googleMap`, `avatarGroup`, `backToTop`, `callout`, `countdown`, `countUp`, `divider`, `kbd`, `media`, `skeleton`, `switch`, `codeBlock`, `empty`, `toolbar`, `searchBox`, `metricCard`, `terms`, `animate`
- **组件查询**：`/admin/demo/component/{alias}` 已覆盖所有 156 组件
- **组件全景**：`/admin/demo/showcase` 展示全部 156 组件（按分类聚合 + 总计数）
- **同步**：xfadmin 资源与源码已同步至 wsf vendor

---

## 本轮：ApexCharts 响应式修复（2026-08-05）

- **问题**：用户报告"调整浏览器宽度时后台顶部.topbar-menu和很多组件错乱、宽度异常"，Playwright 测试发现 `/charts` 页面在调整宽度时出现瞬态横向溢出（最大 107px @ 320px）
- **根因**：ApexCharts 缺少 resize 事件监听（ECharts 已有），调整浏览器宽度时图表未调用 `chart.resize()` 适应新容器宽度；图表宽度配置缺失（默认 null，未强制 100%）；容器约束不足（无 `max-width: 100%` 限制）
- **修复 1**：`src/Components/Chart/ApexChart.php` 默认宽度设为 `'100%'`，确保图表始终适应容器
- **修复 2**：`resources/assets/js/xfadmin.js` 添加 resize 事件监听 + 防抖（150ms），在调整浏览器宽度时自动调用 `chart.resize()`
- **修复 3**：`resources/assets/css/xfadmin.css` 添加图表容器约束（`max-width: 100%` + `overflow: hidden`），防止图表 SVG 超出容器
- **验证**：Playwright 压力测试（静态加载 8 断点 + 调整序列 16 次 + 快速调整 20 次 + JS 错误检查）**全部通过**，所有宽度横向溢出 0px（修复前最大 107px），无 JS 错误
- **文档**：`docs/STYLE_ALIGNMENT.md` 第 4.8 节新增本轮说明
- **同步**：已同步到 `/Users/aha/www/wsf/vendor/zxf/xfadmin/`

## 本轮：响应式布局错乱修复 + DataTable 排序样式美化

- **顶栏不跟随侧栏（响应式错乱根因 A）**：xfadmin.css 原 `.app-topbar { margin: 0 }` 固定清零，JS 未接管时顶栏不随 `--ins-sidenav-width`（235/70/0）收缩而错位。改为 `.app-topbar { margin-left: var(--ins-sidenav-width) }` + `@media (max-width:991.98px){margin-left:0}` 兜底：JS 接管时 inline 优先仍正常，JS 不接管时 CSS 变量跟随侧栏。
- **landing 页窄屏 5px 水平溢出（根因 B）**：landing 下 `.container` padding 清零后 Bootstrap `.row` 的 `-15px` gutter 失去抵消外溢。`.landing-page .content-page { overflow-x: clip }`（clip 不破坏 sticky 顶栏）+ body 兜底，实测 375/576/768/992/1280 各档溢出均为 0。
- **全页响应式审计（Playwright，1920→375）**：`/tables` `/charts` `/widgets` `/apps` `/landing` 五页五档视口 `horizOverflow` 全为 0，无组件越界。
- **DataTable 排序样式美化（重大根因）**：xfadmin.css 全部 DataTable 样式作用域为 `.xf-datatable.dataTable`，但组件 `tableClass()` 从未输出 `xf-datatable` 类 → 表头底纹/排序图标/圆角/已排序列高亮**全部未生效**。修复：`DataTable.php` 的 `tableClass()` 新增 `xf-datatable` 标识类；`.dt-column-order` 统一 1.25em + `border-radius:.3rem` + hover 淡背景；已排序列 `th` 加主色浅底 + 标题 `font-weight:600`。
- **验证（Playwright `/tables`）**：可排序列 `orderDisplay:flex`、图标升序 `\eb26`/降序 `\eb27` 正确切换、点击 `dt-ordering-asc→desc` 状态正常、标题主色 `rgb(94,108,193)` 高亮、暗色无 JS 错误。
- **文档**：`docs/STYLE_ALIGNMENT.md` 第 4.7 节新增本轮说明。

## 本轮：侧边栏菜单一致性 + DataTable 排序验证（用户测试发现专项）

- **侧边栏 active 高亮跟随模板**：删除 xfadmin 强加的 `border-left:3px 主色` + `background:主色 subtle !important` + `color:主色 !important` + `font-weight:600 !important`，交还模板 `.side-nav-item.active>a`（由 `--ins-sidenav-item-active-bg`/`--ins-sidenav-item-active-color` 驱动，暗色自动适配）。实测 active 颜色 rgb(207,223,241)/背景 rgb(41,68,97)/无左边框，与后台模板一致。
- **侧边栏 hover 跟随模板**：删除暗色段强加的 `.side-nav-link:hover { background: rgba(255,255,255,.06) }`，模板 hover 仅变色不加深色背景。
- **子菜单箭头旋转对齐模板**：`rotate(90deg)` → `rotate(-180deg)`（与模板 `.side-nav-item.active .menu-arrow` 一致）。
- **交互验证（Playwright 实测）**：`[data-bs-toggle=collapse]` 点击 `display:none→block`（Bootstrap Collapse 正常），箭头 `matrix(-1,0,0,-1,0,0)`；DataTable 排序 `aria-sort` 点击 `ascending→descending`，`.dt-column-order::before` 三态图标（`\ueb27` 降序）正确显示、首行数据随排序切换；全程无 JS 错误。
- **文档**：`docs/STYLE_ALIGNMENT.md` 第 4.4 节新增侧边栏专项与 DataTable 验证记录。

## 本轮：DataTable 2.x 工具栏/分页布局选择器失效修复

- **根因**：项目 DataTables 为 **2.x**，DOM 结构为 `.dt-container > .dt-layout-row > .dt-layout-cell`（含 `.dt-search`/`.dt-length`/`.dt-paging`/`.dt-info`/`.dt-empty`）。旧 xfadmin.css 沿用 1.x 的 `.dataTables_wrapper .dataTables_*` 选择器，对 2.x **完全失效**，导致搜索框、长度菜单、分页器、信息栏、空数据态均无自定义样式（暗色适配缺失），与模板「工具栏随主题适配」预期不一致。
- **修复**（`resources/assets/css/xfadmin.css`）：将失效的 `.dataTables_*` 选择器具名重写为 2.x 的 `.dt-search`/`.dt-length`/`.dt-paging`/`.dt-info`（保留 `.dataTables_*` 作 1.x 兜底）；空数据态补 `.dt-empty`；`.dt-search input` 设 `min-width:16rem`、`.dt-length`/`.dt-info` 补 `margin-bottom` 留白；暗色下复用 Bootstrap 语义变量自动适配。
- **验证（Playwright 实测，浅/暗双主题，无 JS 错误）**：`.dt-search input` 计算宽度 152.375px（min-width 生效）；`.dt-info` 颜色浅色 rgb(76,76,92)/暗色 rgb(170,184,197)（随 `--bs-secondary-color` 自动切换）；容器实测类名 `dt-container dt-bootstrap5 dt-empty-footer`。
- **文档**：`docs/STYLE_ALIGNMENT.md` 第 4.5 节新增本轮修复说明。

## 本轮：图表组件暗色主题热切换修复

- **根因**：`xfadmin.js` 的 `apexchart`/`echart` 注册函数不读取 `data-bs-theme`——ApexCharts `theme.mode` 恒为 `light`、ECharts `theme` 在 `init` 时固定，切暗色后图表文字/网格/背景与模板脱节；ApexTree/ApexSankey 仅初始化时读了一次主题，不热切换。
- **修复**（`resources/assets/js/xfadmin.js`）：新增 `xfCurrentThemeMode()` + 全局 `MutationObserver` 监听 `<html data-bs-theme>`，触发 `window.__xfApplyChartTheme(mode)`；Apex 注入 `theme.mode` 并热切换 `updateOptions`；ECharts 暗色走 `dispose+init('dark')+setOption` 重建；ApexTree/ApexSankey 登记 `rebuild()` 随主题重渲染。
- **验证（Playwright 实测 `/charts`，浅→暗切换，无 JS 错误）**：Apex 文字 `fill` 由 `rgb(155,166,183)` 变 `rgb(131,145,162)`；ECharts 中心像素由透明 `0,0,0` 变暗色 `16,12,42`；ApexTree/ApexSankey 重渲染正常。
- **文档**：`docs/STYLE_ALIGNMENT.md` 第 4.6 节新增本轮说明。

## 本轮：模板样式一致性收敛（勿覆盖模板已定义类专项）

- **静态审计方法**：自写脚本逐条比对 `xfadmin.css` 与模板 `app.min.css` 的同名选择器 + 高危属性（position/width/margin*/padding*/top/right/z-index/background*/border*/box-shadow/color/font-weight 等），自动列出 xfadmin 覆盖模板且取值不同的冲突点，逐一定性修复。
- **致命回归修复**：`.app-topbar` 补回 `margin: 0`（模板带 `margin-left: var(--ins-sidenav-width)=235px`，fixed 顶栏会被右推、宽度压窄——此前修过但被回退）。
- **布局对齐模板**：`.content-page` 左右内边距由 `0 1.5rem` 改为 `0 .625rem`（跟随模板横向留白，仅补底部呼吸位）；`margin-left` 侧边栏位仍由模板响应式规则提供，不覆盖。
- **取消对模板已定义类的阴影/边框覆盖**：`.card` 仅保留 `transition`（删除硬编码 `box-shadow: var(--xf-shadow-soft)`）；`.modal-content`/`.dropdown-menu`/`.popover` 删除 `box-shadow !important`，交还模板 `--ins-box-shadow` 主题变量（暗色/定制面板切换不再失效）。仅 `.xf-toast-container .toast`（包内自定义）保留阴影。
- **表单控件跟随模板**：`.form-control:focus`/`.form-select:focus` 删除 Bootstrap 默认 `.2rem` 光晕覆盖，交还 INSPINIA `box-shadow:none` 聚焦设计；仅保留 `is-invalid`/`is-valid` 校验态阴影。`.input-group-text` 背景/文字改 `var(--bs-tertiary-bg)`/`var(--bs-body-color)`（暗色自动变深，与模板一致）；`.form-label` 字重改 `var(--ins-font-weight-semibold, 600)`。
- **表格行 hover 去重**：明亮段 `.table-hover` hover 统一为 `var(--bs-primary-bg-subtle)`（暗色自动适配），删除文件末尾冗余重复规则；暗色段同步收敛为语义变量。
- **DataTable 列排序全面修复**：禁用失效的 `th::after` 排序字形（压缩损坏），改用 `.dt-column-header` flex + `.dt-column-order::before` Tabler 三态字形（选择器/升/降），含 hover、键盘焦点、暗色适配、`sorting_1` 底色、点击区铺满。
- **主题默认值对齐模板**：`config/xfadmin.php` 的 `skin` classic→modern、`menu_color` dark→gradient、`sidenav_user` false→true；`Page.php` 改为对所有主题属性显式输出 `data-*`，与浏览器端 `config.js` 回落逻辑对齐。
- **`--ins-topbar-height` 级联修复**：模板该变量曾被手写改为 65px（官方 40px），还原 40px；`--xf-topbar-height` 改为 `var(--ins-topbar-height, 40px)` 跟随。
- **文档**：`docs/STYLE_ALIGNMENT.md` 第 4.3 节补录本轮收敛清单与审计方法、残留无害冲突；本 CHANGELOG 新增本条。
- **同步**：`src/` 与 `resources/` 已 `rsync -a --delete` 到 `/Users/aha/www/wsf/vendor/zxf/xfadmin/`；文档随 `docs/` 一并同步。

## 本轮：新增 9 个组件 + 全量运行时自测 + 分类/模板文档

- **新增 9 个常用组件**（均已通过 `php -l`、全量渲染 smoke、Playwright 交互自测）：
  - `divider` 分割线（带文字/图标/着色）
  - `skeleton` 骨架屏占位（text/circle/rect + 微光动画）
  - `callout` 强调提示框（info/success/warning/danger/primary）
  - `kbd` 键盘按键（多键以 `+` 连接）
  - `media` 媒体对象（图片/头像 + 标题 + 文本，可选整块可点击）
  - `avatarGroup` 头像组（重叠堆叠 + `+N` 溢出，复用 `avatar`）
  - `countdown` 倒计时（逐秒刷新，`data-xf="countdown"`）
  - `countUp` 数字滚动动画（进入视口触发，`IntersectionObserver`）
  - `backToTop` 返回顶部浮动按钮（滚动阈值出现）
  - 全部注册进 `src/XfAdmin.php` 的组件表，并补充 `xfadmin.css` 样式与 `xfadmin.js` 的 `XFAdmin.register` 交互绑定。
- **Bug 修复（基于全量运行时自测）**：
  - `ProductCard` / `ProfilePage` 在缺图时不再输出 `src=""` 破图（改为占位块/占位图标）。
  - `PdfViewer` 在 `url` 为空时不渲染下载链接、JS 不再向资源基址发起 404 请求。
  - **系统性修复**：`XfAdmin::img()` 与 `Component::img()` 对空路径返回透明 1×1 GIF，彻底消除所有组件「空 `src` 破图请求」这一整类问题。
- **运行时自测体系**：新增 `tools` 下的自测脚本思路——`render_all.php` 全量渲染 151 个别名零 fatal；Playwright（`/tmp/selftest.mjs` + 自研路由）对「全部组件」页与 7 个「页面模板」独立页做 **JS 错误 / 控制台错误 / 破图 / 本地 404 / 横向溢出** 全检，结果 **0 错误**；交互组件（countdown/countUp/backToTop）专项验证通过。
- **文档扩充**：新增按分类文档 `docs/categories/{ui,data,navigation,layout,charts,table,form,grid,misc}.md`（由 `tools/gen_category_docs.php` 自动生成，数据来自注册表 + docblock）与 `docs/templates.md`（9 个页面模板用法）；`components-reference.md` 同步至 **149 组件 / 151 别名**；`docs/README.md` 索引补全。

## 本轮：文档补全（全量组件详细参考）+ 代码健壮性收尾

- **文档完整性**：`docs/components-reference.md` 重写为**全量、自动生成**的组件详细参考，覆盖 `src/XfAdmin.php` 注册的全部 **140 个组件 / 142 个别名**（原文档仅 136 且大量条目为「见组件文档注释」占位）。每个组件含：分类、完整类路径、描述、依赖资源插件、全部 `defaults()` 选项（含默认值与行内说明）、公开链式方法、以及基于真实 `defaults()` 的实际调用示例；布局/业务类组件额外附 `defaults()` 源码字面量。新增 `docs/README.md` 文档中心索引。
- **文档同步机制**：新增 `tools/gen_docs.php`，扫描组件注册表并反射 `defaults()` / `assets()` / 公开方法生成参考文档；新增或调整组件后运行 `php tools/gen_docs.php` 即可让文档与代码保持同步。
- **强化**：`DataTable::assets()` 的 `qr` 检测增加 `is_array` 守卫，避免字符串简写列触发 `columnRender(string)` 类型错误（上一轮已修，本轮随文档同步确认）。
- **质量门禁**：`src/` 全量 `php -l`、 `resources/assets/js/**` 全量 `node --check` 均通过；140 个组件类 **0 个缺失描述**（docblock 覆盖完整）；`src/` 无 `TODO/FIXME/dd/var_dump/@deprecated` 残留。

## 本轮：DataTable 二维码渲染器（qr）+ 资源加载补全

- **`qr` 单元格渲染器**：基于 `qrcode-generator`（v1.4.4，MIT，已 vendored 至 `resources/assets/js/plugins/qrcode/`）。内容可为 URL / 纯文本 / 含中文的非 ASCII 内容（初始化时覆盖 `qrcode.stringToBytes` 为 UTF-8，彻底支持中文）；列配置 `'render' => ['type' => 'qr', 'text' => '{home}', 'size' => 96, 'ec' => 'M', 'color' => '#000', 'bg' => '#fff']`，`text` 省略时默认使用单元格数据。`Assets` 注册 `qrcode` 插件，DataTable 检测到 `qr` 列时自动按需注入，加载顺序位于 `xfadmin.js` 之前，渲染前库已就绪。
- 前端交互：点击二维码单元格弹窗放大（`XFAdmin.dialog`，6px 模块、白底黑点）；内容为 `http(s)` 链接且 `download !== false` 时单元格旁额外出现「打开链接」按钮。
- `demo/pages/tables.php` 新增「二维码单元格」卡片演示 URL / 中文文本 / 工号 三种二维码；`docs/tables.md` 渲染器总表与注释同步补充。
- 回归用例 39：校验 `qr` 列按需注入 `qrcode.min.js` 且列配置含 `type=qr`。

## 本轮：模板缺口收官（5 个新组件）+ DataTable 开发者自定义能力 + 弹窗父子页交互桥 + 多语言 i18n

> 逐页枚举 INSPINIA 220 个 HTML 页面比对后的缺口收官轮：metrics / misc-animation / misc-i18 /
> maps-google / charts-apextree / pages-terms-conditions / form-layouts 全部落地。

### 1. 新组件（5 个，均含中文注释与回归用例 35~38）
- `metricCard` 指标卡（metrics.html）：数值滚动计数（进入视口触发，easeOutCubic + 千分位）+ 趋势徽标（正绿升/负红降）+ ECharts 迷你图（donut/pie/bar/area/line）；支持 prefix/suffix/decimals/footer/整卡链接。
- `animate` 动画包装器（misc-animation.html）：animate.css 全集，`load/hover/click/scroll` 四种触发（scroll 用 IntersectionObserver），infinite/delay/speed/repeat 修饰；`load` 触发零 JS 依赖，非循环动画播完自动移除类可重复触发。
- `googleMap` 谷歌地图（maps-google.html）：免 API Key iframe 嵌入，place 地名搜索 / center 经纬度、zoom、roadmap/satellite、语言可配（需外网；离线用 leafletMap）。
- `apexTree` 组织架构树（charts-apextree.html）：apextree 插件（离线可用），节点头像/职位/边框色、四方向、展开收起、缩放工具栏，头像走 `img()` 统一解析，暗色主题自适应画布底色。
- `terms` 条款/协议页（pages-terms-conditions.html）：侧栏目录（sticky + scrollspy 高亮）+ 分节正文 + 更新时间 + 可选「同意」按钮；**目录关闭时不输出 scrollspy 属性**（避免 Bootstrap ScrollSpy 扫描到 `href="#!"` 抛非法选择器异常）。
- `apexSankey` 桑基图（charts-apexsankey.html，收官补遗）：apexsankey 插件 + svg.js（离线可用，Assets 自动按依赖注入 svgdotjs）；节点支持字符串简写（自动补 `title`），连线按 `value` 分配宽度并可单独着色；`order` 列排序 / `options` 原生配置透传 / 缩放工具栏 / 暗色主题字色适配。回归用例 37b。
- **DataTable 增强（单元格 + 操作）**：新增 `file` 渲染器（图标+文件名+人类可读大小+下载按钮，数据支持字符串 url 或 `{url,name,size,icon,download}`）、`avatarGroup` 渲染器（多人头像，超出折叠为 `+N`，无图回退姓名首字母）；新增 `download`（下载附件）、`print`（打印预览弹窗/行数据预览）、`share`（复制分享链接或唤起原生分享）三种行操作。同步补全 `docs/tables.md` 渲染器总表、操作类型表与完整示例。demo/pages/tables.php 新增「文件与协作」卡片。

### 2. DataTable 开发者自定义三件套（PHP + JS）
- **`page` 弹窗页单元格渲染器**：单元格文本变为链接，点击弹窗加载服务端页面；`url`/`title`/`text` 均支持 `{字段}` 行数据占位（URL 自动编码）；`size`/`frame`(iframe)/`reload`(关闭是否刷新表格，默认刷新)/`icon` 可配；复用声明式 `data-xf-page-dialog` 触发器并自动携带本表 id。
- **`js:` 自定义渲染器**：列配置 `'render' => 'js:函数名'` 直接调用开发者全局函数（支持点号路径如 `js:App.render.money`），签名与内置渲染器一致 `fn(data, row, cfg, meta)`；函数缺失或抛异常自动回退纯文本，不破坏表格。亦可继续用 `XFAdmin.cellRenderers.xxx = fn` 注册可复用渲染器。
- **filter_bar 自定义控件**：过滤项传 `['html' => '...', 'width' => 'col-3']` 注入任意 HTML，内部带 `class="xf-filter" data-filter="参数名"` 的控件自动参与查询参数采集，与 16 种内置控件混用。

### 3. 弹窗与父页面交互桥（resources/assets/js/xfadmin.js）
- `pageDialog` 增强：新增 `onClose(reloaded)` 回调；关闭时按需刷新表格（`tableEl`）或整页（`reloadPage`），并派发 `xf:dialog-closed` 事件（detail: url/reloaded）。
- 新增 `XFAdmin.dialogBridge`（弹窗子页 API，iframe 内 postMessage、非 iframe 自动降级本地）：`close()` / `closeAndReload()` / `markReload()` / `toast(msg, variant)` / `inDialog`。
- 父页全局 `message` 监听（仅识别 `__xf:'dialog'` 协议）：支持 close / reload / reload-close / toast 四种动作。

### 4. 多语言 i18n（misc-i18.html，纯前端，详见 docs/i18n.md）
- `XFAdmin.i18n`：`set(code)` 切换（fetch `data/translations/{code}.json` → 应用 `[data-lang]` → localStorage 记忆 → `xf:lang-changed` 事件）、`t(key)`、`apply(root)`、`base` 可覆盖（默认由 xfadmin.js script src 自动推导）。
- 首次翻译备份原文到 `data-xf-i18n-orig`，`set('')` 精确恢复；翻译文件缺失静默保持原文；启动自动恢复上次语言。
- Topbar 语言菜单（`data-lang-code`）自动接线，点击即切换。包内内置 7 语言 JSON（INSPINIA 原始数据）。

### 5. Form 布局（form-layouts.html）
- 新增 `layout`：`vertical`(默认) / `horizontal`(标签左置，CSS Grid 两栏，`label_width` 控制标签列宽 px，≤575px 自动回退纵向) / `inline`（等价旧 `inline => true` 写法，向后兼容）。

### 6. 其它
- `xfadmin.css` 末尾新增：指标卡悬浮抬升、条款目录左边框高亮、横向表单 Grid 布局、page 单元格指针、gmap/apextree 容器等样式段。
- demo：widgets 页新增 MetricCard×4 / i18n 演示 / Animate×3 / Terms；charts 页新增 ApexTree + GoogleMap；tables 页新增「开发者自定义」卡片（js: 渲染器 + page 弹窗单元格 + 自定义过滤控件）。
- 测试：`tests/regression.php` 新增用例 35~40，全量 PASS；Playwright 运行时自测 6 页 0 pageerror、0 破图，交互级验证（i18n 切换 / 计数动画 / page 弹窗 / dialogBridge toast / 自定义过滤控件）全 PASS。
- 文档：新增 `docs/i18n.md`；`docs/tables.md` 补「自定义过滤控件 / page 渲染器 / js: 渲染器 / dialogBridge」四节；`docs/charts.md` 补 apexTree/googleMap；`docs/components-reference.md` 补 5 组件详参；`docs/forms.md` 修正 layout 说明与实现一致。

---

## 本轮：鲁棒性 / 性能 / 一致性增强（has 大小写不敏感、DataTable 延迟渲染与滚动、空表格结构合法化、全量回归用例 29-34）

### 1. `XfAdmin::has()` 大小写不敏感（src/XfAdmin.php）
- 此前 `has()` 用 `array_key_exists`（精确匹配），而 `component()` 有大小写不敏感兜底（`XfAdmin::datatable()` 与 `XfAdmin::dataTable()` 都能命中）。两者行为不一致。
- 已让 `has()` 与 `component()` 一致：精确命中优先，否则大小写不敏感兜底。回归用例 29 覆盖三态（精确 / 小写 / 大写 / 不存在）。

### 2. DataTable 性能与布局选项（src/Components/Table/DataTable.php）
- 新增 `scroll_y`：固定高度纵向滚动区（如 `'420px'`），大表在有限视口内滚动而不撑长页面。
- 新增 `defer_render` 自动延迟渲染：客户端数据集 **行数 ≥ 100 时自动开启** `deferRender`（仅渲染可视行，显著降低首屏 DOM 构建耗时）；传 `defer_render => false` 可强制关闭（保留「全选所有行」的 DOM 行为）。小表与显式禁用均不开启。
- `scroll_x` / `fixed_columns`（左右固定列，CSS sticky 实现）此前已支持，本轮补回归用例 30 验证接线。

### 3. DataTable 空表格结构合法化（src/Components/Table/DataTable.php）
- 此前渲染的 `<table>` 仅含 `<thead>`，无 `<tbody>`，结构非法且初始化前会有布局抖动。
- 现始终输出 `<tbody></tbody>`，DataTables 在客户端/服务端填充行，HTML 始终合法。回归用例 33 验证空 columns/data 不抛异常且含 thead/tbody 容器。

### 4. 资产解析幂等性与外链透传（回归用例 34）
- 验证 `XfAdmin::asset()` 二次调用不重复拼接基址、`XfAdmin::img()` 对 `http(s)://` 与 `data:` URI 原样返回、相对路径经 `asset` 解析。

### 5. 测试
- `tests/regression.php` 新增用例 29-34（has 一致性 / scroll_y·scroll_x·fixed_columns 接线 / 大数据自动 deferRender / 小数据不开启 / 显式关闭 / 空表格渲染 / asset 幂等）。
- `smoke.php` + `regression.php` 全 PASS；跨 9 个 demo 页面的 Playwright 运行时自检：0 pageerror、0 本地破图、0 横向溢出。

---

## 本轮：DataTable 交互增强五件套（批量操作 / 行明细 / 行分组 / 状态持久化 / 一键导出）+ 多处缺陷修复

### 1. PHP：DataTable 新增 5 项配置（src/Components/Table/DataTable.php）
- `bulk`：批量操作。渲染批量操作栏（`.xf-dt-bulk`，勾选后显示已选数量），动作按钮支持 `label/icon/class/url/method/confirm/reload`，`url` 的 `{ids}` 占位自动替换为选中行 id；自动在最前注入选择列（`xf-dt-select-col`）。
- `row_detail`：行明细展开。`true` 或 `['columns'=>[...]]`，注入明细列（`xf-dt-detail-col`）；与 `responsive` 首列互斥（启用明细时自动关闭响应式）。
- `row_group`：行分组（本地数据源）。兼容字符串字段名与 `['data'=>..,'empty'=>..]` 两种写法（此前 demo 卡片 1 的 `'row_group'=>'office'` 一直未接线，本轮真正生效）。
- `state_save`：接线 DataTables 原生 `stateSave`（排序/分页/列显隐持久化 localStorage）。
- `export`：`true`（全格式）或数组指定导出按钮；含 `pdf` 时在 `assets()` 声明中自动加载 `datatables-pdf`（pdfmake）。

### 2. JS：新增 `XFAdmin.bindRowDetail` / `XFAdmin.bindBulk`（resources/assets/js/xfadmin.js）
- `bindRowDetail`：行首箭头按钮 → `row.child()` 展开键值详情（标签复用列头 title），`draw.dt` 后自动重注入按钮。
- `bindBulk`：行复选框 + 表头全选（含半选态 indeterminate）+ 批量操作栏（确认弹窗 → `XFAdmin.request` 提交 → 成功 toast → 服务端 `ajax.reload` / 本地 `draw`）。
- 行分组 `drawCallback`：按字段插入分组标题行（`.xf-dt-group-row`），colspan 按可见列数计算。

### 3. 缺陷修复
- **PHP**：`data-xf-config` 的 `json_encode` 补充 `JSON_HEX_TAG|JSON_HEX_AMP`（防 `</script>`、`&` 在属性中裸露）；所有 `data=null` 列统一补 `defaultContent`（此前仅操作列有，辅助列会触发 DataTables "Requested unknown parameter" 警告）；`stateSave` 赋值曾发生在 `$config` 拷入 `$xfConfig` 之后导致丢失（已提前）；`thead th` 现输出列 `class`（前端依赖 `thead th.xf-dt-select-col` 定位全选框）。
- **JS**：`idSafe()` 原会剥离 `[]` 等字符（`roles[]` 字段在 `formDialog.collect()` 中静默丢失），改为仅转义引号/反斜杠；`bindBulk` 中批量按钮位于表格外，`$el.find(this)` 空集 bug 修复为直接包装；`data-reload="0"` 判定改用 `attr()` 避免 jQuery `.data()` 数字歧义。

### 4. CSS（resources/assets/css/xfadmin.css）
- 新增 DataTable 增强样式段：选择列/明细列固定 40px 居中、明细展开面板、分组标题行（左色条徽标）、批量操作栏（入场动画）、表头底纹/圆角、行 hover、空态、列筛选行等整体美化。

### 5. 演示与测试
- `demo/pages/tables.php`：数据补充自增 `id`；新增卡片 7「交互增强」完整演示（批量启用/停用/删除 + 行明细 + 状态持久化 + copy/excel/csv 导出）。
- `tests/regression.php`：新增用例 26-28（五件套接线 / 辅助列顺序 / row_detail 与 responsive 互斥 / 配置 JSON `</script>` 不裸露）。
- 验证：`node --check`、`php -l`、smoke/regression 全 PASS；Playwright 运行时实测（明细展开、勾选批量栏计数、全选/半选、确认后请求 + toast、翻页后控件重注入、分组行渲染、13 个导出按钮）零 JS 错误。

---

## 本轮：页面弹窗通用化（pageDialog）+ DataTable「新增」弹窗按钮

### 1. JS：`XFAdmin.pageDialog(url, opts)` 通用页面弹窗（resources/assets/js/xfadmin.js）
- 原 `editPage` 升级为通用底层 `pageDialog`（拉取服务端页面 → 提取 `[data-xf-page-content]` → 表单 AJAX 接管 → 422 回填 → 成功刷新表格），`editPage` / `createPage` 成为语义化别名（默认标题「编辑」/「新增」），新增 `opts.onLoaded(body, modal)` 回调。
- 新增声明式触发器：任意元素加 `data-xf-page-dialog="url"` 即点击弹窗加载该页面；可选 `data-xf-title` / `data-xf-size` / `data-xf-frame`（iframe 模式）/ `data-xf-table`（提交成功后刷新指定表格）/ `data-xf-reload="false"`。
- 编辑动作弹窗标题兼容 `title` 键（原仅 `editTitle`），二者均支持 `{field}` 占位。

### 2. PHP：DataTable 新增 `create` 选项（src/Components/Table/DataTable.php）
- `'create' => '/xx/create'` 或 `['page'=>..,'label'=>..,'title'=>..,'size'=>..,'frame'=>..,'icon'=>..,'class'=>..]`，在表格上方渲染「新增」按钮（`.xf-dt-create`），点击后以弹窗加载服务端新建页面，提交成功自动刷新本表格。

### 3. 演示闭环（demo/）
- `demo/router.php` 新增 HTML 片段端点：`GET /api/demo/staff/{id}/edit` 与 `GET /api/demo/staff/create`（返回带 `[data-xf-page-content]` 的表单片段，提交走既有 Mock JSON 端点）。
- `demo/pages/tables.php` 新增卡片 6「弹窗加载服务端页面」：编辑按钮 page 模式 + `create` 新增按钮完整演示。

### 验证
- `node --check`、全量 `php -l`、`tests/smoke.php`、`tests/regression.php` 全 PASS；demo `/tables` 页按钮/动作接线与三端点（edit/create/store）实测 200。

---

## 本轮：DataTable 富单元格全家桶 + 个性化详情引擎 + 编辑/删除闭环

### 1. 新增 8 个单元格渲染器（resources/assets/js/xfadmin.js）
- `tooltip` 悬浮提示（Bootstrap Tooltip，`text` 模板 + `length` 截断展示）；`popover` 气泡提示（点击/聚焦弹出，`title`/`content` 支持 `{field}` 占位）。渲染后每次 `draw.dt` 自动初始化 Bootstrap 实例。
- `toggle` 按钮式状态切换：点击提交 `url`（POST）后翻转按钮文案/配色/图标，失败自动保持原状态；派发 `xf:toggle` 事件供业务扩展。
- `status` 彩色状态点、`trend` 涨跌趋势（红降绿升 + 图标）、`sparkline` 迷你趋势图（内联 SVG line/bar，零第三方依赖）。
- `timeline` 单元格时间线：值为 `[{time,title,text,color}]`，默认展示 `max` 条，超出出现「查看全部」按钮弹窗展示完整时间线。
- `dropdown` 单按钮下拉操作组；`buttons` 按钮组别名（与 `actions` 等价）。PHP 侧 `RENDER_SHORTCUTS` 同步登记 8 个快捷键，交互列默认禁排序范围扩大。

### 2. 行详情引擎（`XFAdmin.viewRow` 重写，彻底解决"详情内容单一"）
- 5 种布局：`kv`（默认键值对）/ `profile`（头像档案头 + 双列 kv）/ `tabs`（分区标签页）/ `sections`（分区堆叠）/ `template`（任意 HTML 模板，占位符自动转义）。
- 8 种分区类型：`kv` / `table`（子表格）/ `timeline` / `stats`（统计卡）/ `tags` / `progress` / `images` / `html`。
- `ajax` 详情接口：打开弹窗时拉取 `/api/x/{id}` 并合并进行数据展示（列表轻、详情全）。
- 零配置增强：省略配置时自动复用表格列头中文名（`__xfColMeta`）与列渲染器展示，详情弹窗与表格观感一致。

### 3. 编辑 / 删除操作闭环
- `action: delete` 新语义：确认框 → `ajax`（默认 DELETE）→ toast → 服务端表格自动刷新；本地数据源省略 `ajax` 时直接移除行。
- 编辑弹窗标题 `editTitle` 支持 `{field}` 占位插值；自动生成表单时字段标签复用列头中文名。

### 4. 基础缺陷修复
- **修复 `/tables` 演示页空白**：`demo/pages/tables.php` 末尾 `return $page;` 被 `match` 丢弃导致整页无输出，改为 `echo $page;`（"页面不显示"的直接根因）。
- `Component::raw()` 支持闭包惰性内容（`content` 传闭包不再致命错误）；`XfAdmin::component()` 别名解析大小写不敏感兜底（`datatable`/`dataTable` 等价）。

### 5. 演示与 Mock 闭环（demo/）
- `demo/router.php` 新增 Mock API `/api/demo/*`：GET 详情返回增量字段（登录记录/项目/安全日志时间线），POST/PUT/PATCH/DELETE 返回标准 JSON，让编辑、删除、状态切换、详情拉取在纯静态演示中形成完整闭环。
- `demo/pages/tables.php` 新增两张卡片：「全渲染器矩阵」（19 列覆盖全部渲染器 + 左2右1固定列 + 表头吸顶 + 三闭环操作）与「个性化详情布局」（同一行数据四种完全不同的详情弹窗：档案式/标签页/分区式/模板式）。

### 验证
- `node --check xfadmin.js`、全量 `php -l` 通过；`tests/smoke.php`、`tests/regression.php` 全 PASS。
- Playwright 真实浏览器闭环测试：5 表渲染、tooltip/popover 弹出、toggle 翻转、编辑表单保存（PUT）、删除确认（DELETE + 行移除）、单元格时间线弹窗、四种详情布局差异化渲染 —— 全部通过；本地破图 0、JS 错误 0。

---

## 本轮：组件文档补全 + 业务组件演示 + 约定加固

### 1. 完整文档补全（docs/components-reference.md）
- 审计发现 136 个已注册组件中有 30 个此前缺失独立文档条目：`menu`、布局 `landing`，以及业务/数据组件 `orders`、`orderDetails`、`customers`、`clients`、`sellers`、`projects`、`projectDetails`、`projectTeamBoard`、`roles`、`profilePage`、`emailApp`、`chatApp`、`outlook`、`blogArticle`、`forumThread`、`companyCard`、`contactCard`、`reviewList`、`todoList`、`voteList`、`issueTracker`、`invoiceDetail`、`invoiceCreate`、`productDetails`，杂项 `masonry`、`pinBoard`。
- 已为上述 30 个组件逐一补写「关键参数 + 输入示例 + 输出/行为」条目（按源码的 `defaults()` 与类注释逐字核对），并在文末新增「业务 / 数据 / 导航 / 杂项组件补遗（本轮补全 30 个）」章节。**当前 136 个已注册组件 100% 均有文档**。

### 2. 业务组件实时演示（demo/）
- 新增 `demo/pages/apps.php`：集中渲染全部 30 个业务/数据/导航/杂项组件，便于对照文档查看实际效果（已通过渲染自测，输出约 83KB 无异常/警告）。
- 新增 `demo/pages/landing.php`：独立落地页（`XfAdmin::landing()` 返回完整 `Stringable` 页面）。
- `demo/index.php` 菜单与路由同步接入 `/apps`、`/landing`；回归测试（路由↔菜单一致性、页面可达性）全部通过。

### 3. 资源解析约定加固（src/Components/Data/ReviewList.php）
- 评分星图由直接 `XfAdmin::asset('images/ratings.svg')` 改为 `$this->img('ratings.svg')`，统一走组件/静态上下文的图片解析约定（外链 / data URI 自动原样返回、空值返回空、其余按 `images/` 解析），消除潜在的解析不一致。

### 验证
- `php tests/smoke.php`：135 个组件全部渲染通过。
- `php tests/regression.php`：ALL REGRESSION PASSED（含路由/菜单一致性、DataTable、转义、空数据渲染）。
- 新建演示页渲染自测无异常/警告。

---

## 本轮：骨架 / 整页组件实时预览 + LockScreen 修复

### 1. LockScreen 组件修复（包内 `src/Components/Layout/LockScreen.php`）
- 修复两处缺陷：原实现只输出 HTML 片段（无 `<!DOCTYPE>`/`<head>`/资源引用，独立访问完全无样式）、且结尾多输出一个 `</div>`（标签不平衡）。
- 重写为与 `AuthPage` 一致的完整文档组装：主题属性（skin/mode）、favicon、`Assets::head()/scripts()`、`resetCollected()` 防多文档污染；样式类对齐 `auth-box` 体系；新增 `title/below/copyright/favicon/head/scripts/theme/lang` 选项（原有 `user/action/heading/text/brand` 兼容不变）。

### 2. 骨架 / 整页组件实时预览（演示宿主 `wsf/Modules/Admin`）
- 「页面与布局」分类下 11 个 `render=false` 组件（Page/Sidenav/Topbar/Footer/Customizer/AuthPage/ErrorPage/ComingSoon/Maintenance/LockScreen/Landing）的详情页由纯文字说明升级为 **iframe 内嵌真实渲染 + 新窗口打开**。
- 新增路由 `GET /admin/demo/preview/{alias}`（`DemoController::preview`，alias 白名单约束、非法 404）：整页组件复用页面模板渲染；骨架组件构造聚焦该部件的完整演示页（统计卡片 + 说明卡 + 多级菜单 + 顶栏通知/用户菜单 + 页脚 + 定制面板）。

### 验证
- 12 个预览页全部输出完整文档（含 3 个基础 CSS + app/xfadmin JS）、详情页均内嵌对应 iframe、非法 alias 404；包内 smoke/regression、企业链路自测、8 个组件组页渲染全部通过。

---

## 本轮：企业应用示范落地（宿主端 41 个企业管理数据集 + DSL 驱动闭环）

> 本节改动位于演示宿主 `wsf/Modules/Admin`（非包内），用于验证并示范 XfAdmin 组件在真实企业后台中的完整闭环用法。

### 1. 字段 DSL 驱动的企业应用目录（`Services/EnterpriseCatalog.php`）
- 以 `[name, label, type, opts]` 一处声明字段，自动派生：演示数据生成规则、DataTable 列（富单元格渲染）、过滤工具栏（select/select2/switch/range/daterange/关键词）、DataSet 过滤器（`=`/`like`/`>=`/`<=`/`date_from`/`date_to`）、行编辑白名单与编辑模态表单、统计卡片。
- 覆盖 5 大分区 31 个模块 41 个数据集：内容与创作（文章/博客/CMS/相册/文档/知识库）、营销与客户（CRM/订单/客服/工单/短链/舆情）、自动化与数据（爬虫/数据采集/定时任务/RPA/AI 办公/BI）、供应链与制造（ERP/WMS/SCM/SRM/TMS/EAM/MDM/DMS）、组织与协同（OA/HRM/PM/任务/BPM/低代码/ESB）。

### 2. 演示数据层（`Services/EnterpriseData.php`）
- 确定性生成（`mt_srand(crc32(dataset))`）+ 缓存持久化：行编辑 / 单元格开关 / 删除跨请求可见，形成真实管理闭环；编辑值按字段类型规范化（int/money/switch 等），非白名单字段拒绝。

### 3. 统一入口与接线
- 新增 `EnterpriseController`（`GET /admin/app/{module}/{page?}`）：统计卡片 + 服务端 DataTable（过滤栏 / 行编辑模态 / 行删除 / 开关单元格 / 导出按钮 / 固定列滚动）。
- `DataController` 三个写接口与查询接口按 `EnterpriseCatalog::has()` 分流至企业数据层；未知数据集仍 404。
- `AdminLayout::menu()` 由 EnterpriseCatalog 自动生成 5 个分区菜单（单页模块直链、多页模块二级菜单）。

### 验证
- 全链路自测 ALL PASS：41 个数据集派生配置完备、6 个抽样页面真实渲染（7 万+ 字节/页）、分页/枚举/范围/关键词过滤、行编辑（白名单拦截）、单元格开关、删除持久化、未知数据集 404；8 个组件演示组页在新菜单下渲染无回归；包内 smoke/regression 全部通过。

---

## 本轮：健壮性 & 安全加固（空数据渲染基线 + 转义纵深防御 + 演示补全）

### 1. 配置序列化纵深防御
- `src/Components/Component.php` 的 `initAttrs()` 在 `data-xf-config` 的 JSON 编码中新增 `JSON_HEX_TAG | JSON_HEX_AMP`（原有 `JSON_HEX_APOS | JSON_HEX_QUOT` 保留）。将 `< > &` 一并转义，杜绝配置中 `</script>` 断标签或 `&` 误解析导致的注入/解析异常（属性引号逃逸原本已防护，此为纵深防御）。

### 2. 纯文本槽位转义（XSS 加固）
- `Data/ActivityFeed.php` 的 `text` 为动态正文（多为用户生成内容），由 `raw()` 改为 `e()` 转义输出，避免存储型 XSS。说明：`ProjectActivity.desc`、 `Article.body`、 `Faq.answer`、 `Widget.value/footer`、 `ProductCard.price`、 `Toast.body`、 `ProfileHeader.actions` 等属于“开发者主动传入富文本/HTML”的槽位，保持 `raw()` 透传（符合组件库设计预期）。

### 3. 健壮性基线（生产可用）
- 全量 135 个具体组件在**空数据 `[]`** 下渲染：经审计**零异常、零 PHP 警告**（仅抽象基类 `Component` 不可实例化属正常）。
- 回归测试新增 **第 24 组**：遍历 `src/Components` 全部具体组件，以 `[]` 渲染并捕获 `Throwable` 与 `E_WARNING/E_NOTICE`，断言 `$bad === 0`，锁定“空/缺键数据不崩溃”的生产基线。
- 回归测试新增 **第 25 组**（安全性）：对 `ActivityFeed` 注入 `<script>` 文本与 `" onmouseover="` 属性断点，断言输出中无裸 `<script>`、引号/事件处理器不逃逸、`<` 被转义为 `&lt;`。

### 4. 演示补全（可见性 + 集成冒烟）
- `demo/pages/widgets.php` 新增区块覆盖 P7 数据卡片类：`StatCard`（4 张统计卡）、`Widget`（icon/progress 两种）、`TeamMember`（成员网格）、`Testimonial`（用户证言）、`ActivityFeed`（动态流）、`Chip`（头像/图标/可关闭/链接四种）、`VoteList`（投票）。既展示对齐成果，也作为组件集成冒烟。

### 验证
- 全量 `php -l` 0 错误；regression 第 24/25 组新增并 **ALL PASSED**；smoke **ALL PASSED**。

---

## 本轮：样式对齐 P7（其余组件收尾：头像统一 + 卡片对齐 + 全量中文注释补强）

### P7 · 头像收尾（P2 遗留"拼接式"裸头像清零）
- **回归测试第 16 组原为"扫源码"方式**：`preg_match('/<img[^>]*rounded-circle[^>]*width="\d+"/', $code)`。但组件内头像 img 多经 `$this->e(...)` 拼接，PHP 的 `->` 操作符含 `>` 字符，导致 `[^>]*` 在 `->` 处提前终止，**对所有拼接式 img 假通过**——`Testimonial` / `Chip` 长期漏检却显示"通过"。
- **改为扫描组件渲染后的 HTML 输出**（渲染结果不含 `->` 操作符，正则可靠命中），并新增正向校验：`Testimonial` 输出含 `class="avatar avatar-sm"`、`Chip` 输出含 `class="avatar avatar-xs"`。
- **修复三处拼接式裸头像**（统一 `.avatar` 包裹，移除 `width/height` 表现属性）：
  - `Data/Testimonial.php`：44px 裸 `<img class="rounded-circle" width="44" height="44">` → `<span class="avatar avatar-sm flex-shrink-0"><img class="img-fluid rounded-circle"></span>`。
  - `UI/Chip.php`：20px 裸 `<img class="rounded-circle" width="20" height="20">` → `<span class="avatar avatar-xs flex-shrink-0"><img class="img-fluid rounded-circle"></span>`。
  - `Data/VoteList.php`：作者头像 `<img class="img-fluid avatar-xs rounded-circle">`（尺寸类直挂 img）→ `<span class="avatar avatar-xs flex-shrink-0"><img class="img-fluid rounded-circle"></span>`，与全局头像规范一致。

### P7 · 卡片对齐 & 全量中文注释补强
- 复查 P7 范围的 `StatCard` `Widget` `ActivityFeed` `Timeline` `TeamMember` `Testimonial` `ReviewList` `VoteList` `ProfileHeader` `BlogList` `BlogArticle` `Article` `ForumThread` `SearchResults` `ProductCategories` `Sellers` `SellerDetails` `Projects` `ProjectActivity` `ProjectDetails` `ProductDetails` `Clients` `Customers` `CompanyCard` `ContactCard` `Chip` 等：头像均走 `.avatar` 包裹（或尺寸类直挂容器，二者 INSPINIA 均认可），卡片均用 Bootstrap/INSPINIA `card`/`card-body`/`card-header`/`badge-soft` 体系，无自造类名。
- 全量 134 个组件类均带中文文档注释（含用法示例）；关键逻辑补内联中文注释（如 `TeamMember` 有图/无图同尺寸对齐、`VoteList` 作者头像包裹说明）。

### 验证
- 全量 `php -l` / `node --check` 0 错误；regression 第 16 组改为渲染扫描并新增 Testimonial/Chip 正向校验 **ALL PASSED**；smoke ALL PASSED。

---

## 本轮：样式对齐 P6（DataTable 进阶：列筛选 / 导出 / 密度 / 完整过滤栏）

### P6 · 导出按钮修复（关键 bug）
- `Table/DataTable.php` `mapButton()` 原把 `copy/csv/excel/print` 直接当 DataTables `extend` 字符串（DataTables 仅认 `copyHtml5/csvHtml5/excelHtml5/printHtml5`，无 `copy` 类型）→ 导出按钮在控制台报 "Unknown button type" 且静默失效。
- 已改为正确 html5 extend，并补 Tabler 图标文本：`copy`→`ti-copy`、`csv`→`ti-file-text`、`excel`→`ti-file-spreadsheet`、`print`→`ti-printer`、`pdf`→`ti-file-type-pdf`、`colvis`→`ti-columns`。依赖 `datatables` 资源自带 `buttons.html5.min.js`/`buttons.print.min.js`/`jszip.min.js`；PDF 由 `assets()` 自动挂载 `datatables-pdf`。

### P6 · 密度切换（新增）
- `buttons => ['density']` 注入 `xf-btn-density` 包内扩展按钮；点击在 `<table>` 上切换 `.xf-dt-compact` 类（收紧 `thead th`/`tbody td` 内边距与字号，紧凑↔宽松）。
- 初始化可用 `density => 'compact'` 直接以紧凑态渲染（覆盖 `tableClass()` 追加 `xf-dt-compact`）。

### P6 · 列筛选 columnFilters
- `column_filters => true` 在表头下方渲染 `xf-filter-row` 每行（输入/下拉），按列实时筛选；`xfadmin.css` 新增 `.xf-filter-row` 样式（浅底、紧凑内边距）。

### P6 · 完整过滤栏 filter_bar（含本地模式）
- `xfadmin.js` `datatable` 模块 `reloadWithFilters` 新增**本地模式**：无 `ajax` 时，按 `data-filter` 名经 `colIndexByName`（`column.dataSrc()` → 列索引）映射到列并 `table.column(ci).search(fv)`，过滤栏对本地数据同样实时生效。
- `demo/pages/tables.php` 重构为三卡示范：① 基础数据表（行分组/排序/多选/固定表头）② 列筛选示范 ③ 完整过滤栏 + 工具栏（复制/CSV/Excel/打印/列显隐/全屏/密度切换），让全部能力可见。

### 验证
- 全量 `php -l` / `node --check` 0 错误；regression 新增第 22–23 组（密度切换 / 过滤栏+导出）**ALL PASSED**；smoke ALL PASSED。

---

## 本轮：样式对齐 P5（Nestable + Masonry + Calendar）

### P5 · 嵌套拖拽列表（对齐 misc-nestable.html）
- `Misc/Nestable.php` 从旧「jQuery Nestable `dd-*`」体系改为 **INSPINIA v4 原生 `.nested-sortable`**（SortableJS）结构：根 `list-group.nested-sortable`，子级在 `list-group-item` 内嵌 `list-group.nested-sortable`，递归渲染 `children`；`handle` 模式加 `.sort-handle` 把手；`input` 提供隐藏域在拖拽后写入 id 序列。
- `xfadmin.js` 新增 `nestable` 模块：对容器内所有 `.nested-sortable`（含嵌套）以 `group:'nested'` 初始化 SortableJS（ghostClass/animation/fallbackOnBody 与模板一致），拖拽结束同步隐藏 input。
- `xfadmin.css` 补全 `.nested-sortable` 视觉（浅底虚线边框容器、卡片项、把手色、拖拽态 `.sortable-drag` / `.sortable-item-ghost`）。

### P5 · 瀑布流（对齐 misc-masonry.html）
- `Misc/Masonry.php` 从 CSS 多列 `masonry-x` 改为 **INSPINIA 原生 `row` + `col-*`** 结构：`<div class="row g-4" data-xf="masonry" data-masonry>` + 子项 `<div class="col-xl-N col-md-6 masonry-cell">`（`columns` 2/3/4 → xl 跨度 6/4/3）。
- `xfadmin.js` 新增 `masonry` 模块：`global.Masonry` 存在时用 `itemSelector:'.masonry-cell'` + `percentPosition` 初始化（图片加载后重排，缺失则 setTimeout 兜底）；未加载时自动降级为 Bootstrap 网格（不破版）。
- 注册 `masonry` 资产（`plugins/masonry/masonry.pkgd.min.js`）。

### P5 · 日历（对齐 calendar.html）
- `Misc/Calendar.php` 包在 `.card` 内；提供 `externalEvents` 时渲染左侧「可拖拽事件」栏（两栏布局，含 `新建事件` 按钮 + `#external-events` 芯片），右侧 FullCalendar。
- 配置补齐 INSPINIA 同款选项：`themeSystem:'bootstrap'`、`headerToolbar`（月/周/日/列表切换）、`buttonText`（中文）、`editable/droppable/selectable/nowIndicator/dayMaxEvents`；事件 `className` 用 `bg-X-subtle text-X border-start border-3 border-X` 风格（与模板外部事件一致）。
- `xfadmin.js` `calendar` 模块新增：当 `config.externalEvents` 为真且 `FullCalendar.Draggable` 存在时，对 `#external-events` 初始化拖拽源（`itemSelector:'.external-event'`，`eventData` 取 `data-class`）。

### 验证
- 全量 `php -l` / `node --check` 0 错误；regression 新增第 19–21 组（Nestable/Masonry/Calendar 结构）**ALL PASSED**；smoke ALL PASSED；demo 6 页 HTTP 200、0 PHP 错误。

---

## 本轮：样式对齐 P4（看板 Kanban + 邮件中心 EmailApp/MailList/Outlook）

### P4 · 看板重写（对齐 project-kanban.html）
- `Data/Kanban.php` 重写为 INSPINIA 原生的 `.kanban-app` 结构：`.card` 外壳（card-header 含 `app-search` 搜索框 + 新增按钮）/ `.card-body.p-0` > `.kanban-content`(bg-light) > `.kanban-board`(列) > `.kanban-item`(列头，标题带计数 + 新增) + `.kanban-board-group.px-3[data-simplebar data-column]` > `ul.list-unstyled[data-kanban-list data-plugins=sortable]` > `li.kanban-item` > `.card.shadow.border-light`。
- 卡片：顶部 `badge-soft-{variant}`(带 `ti-point-filled`) 标签 + 下拉操作菜单；`link-reset` 标题；`avatar-group-xs` 成员 + 截止日期(`ti-calendar-time`) + 可选评论/附件；底部进度条(`progress-bar`)。
- `xfadmin.css` kanban 段重写为兼容型：移除与 `.kanban-app` 上下文冲突的覆盖（列宽/排列由 app.min.css 提供），仅保留抓取光标 + 卡片悬停微浮起。
- `xfadmin.js` kanban 模块补充：顶栏搜索按卡片文本过滤并实时更新列计数；新增按钮 `xf.kanban.add` 事件。
- 注册 `simplebar` 资产（`src/Assets/Assets.php`），供 `data-simplebar` 卡片组滚动。

### P4 · 邮件中心重写（对齐 email.html）
- `Data/EmailApp.php` 三栏 `.email-app`：左 `list-custom` 文件夹 + 中 `table table-hover table-select` 邮件行（勾选 `email-item-check` / 星标 `email-action-btn` / `avatar-xs` 头像 / 发件人 / `link-reset stretched-link` 主题+预览 / 时间 / 附件 `ti-paperclip`）+ 右阅读窗格(回复/转发)。未读行浅底 + 主题加粗。
- `Data/MailList.php` 改为与 EmailApp 一致的表格式邮件行（紧凑卡片版，复用于仪表盘）。
- `Data/Outlook.php` 列表头像 `avatar-sm`→`avatar-md`，对齐 outlook.html。
- `xfadmin.css` 新增 `.email-table` 段：`tr{position:relative}`（支撑 stretched-link 整行可点）、未读态、`email-action-btn` 星标色、激活文件夹态。
- `xfadmin.js` 新增 `email` 模块：列表内 `data-email-search` 防抖过滤邮件行。

### 验证
- 全量 `php -l` / `node --check` 0 错误；regression 新增第 17–18 组（Kanban 结构 / EmailApp+MailList 表格式邮件行）**ALL PASSED**；smoke ALL PASSED；demo 6 页 HTTP 200、0 PHP 错误。

---

## 本轮：样式对齐 P2（散落头像统一）+ P3（画廊/订单重写）+ xftable 交互模块

### P2 · 散落头像统一（10 处裸头像清零）
- `TeamMember`(80px→avatar-xxl)、`ActivityFeed`(40px→avatar-md)、`ProfileHeader`(96px→avatar-xxl)、`MailList`(36px→avatar-md)、`CommentThread`(40px→avatar-md)、`ChatBox`(36px→avatar-md / 32px→avatar-sm)、`BlogList`(28px→avatar-xs)、`ProjectDetails`(24px→avatar-xs)：全部由裸 `<img rounded-circle width=NN>` 改为 `.avatar avatar-{size}` 包裹结构；占位缩写与图片头像同尺寸（避免卡片高度跳动）。`ProductDetails` 的 64px 为商品缩略图非头像，保留。
- **事实修正（枚举核对）**：INSPINIA 真实惯例中尺寸类可直接作容器（`avatar-md` 直挂 2782 次 vs `.avatar avatar-sm` 组合 80 次），`xfadmin.css` 已兼容两种写法；唯一禁止的是裸表现属性写法——回归第 16 组自动扫描全部组件源码拦截回归。

### P3 · 画廊重写（对齐 misc-gallery.html）
- `Data/Gallery.php` 重写：card 容器 + card-header（`app-search` 搜索框 + `btn-ghost-primary` 分类筛选钮组）+ `row-cols` 响应式栅格 + 单项 `card border-0` + `badge-label` 分类角标 + `a.image-popup > img.card-img.rounded-2` 灯箱结构；搜索/筛选/Masonry 三者联动（任一变化后重排）。grid 模式按 `--xf-ratio` 等比裁切，masonry 模式保留原始比例。
- `xfadmin.css`：画廊段按新结构重写（aspect-ratio 裁切、悬停渐变浮层、筛选钮组）；新增 `.xf-card-search` 通用卡片内搜索框样式（修复框架 `.app-search-icon` 在白底卡片强制半透明白导致图标不可见）。

### P3 · 订单列表重写（对齐 ecommerce-orders.html）+ xftable
- `Data/Orders.php` 重写：模板同款 `table-custom table-select table-hover` + `thead-sm bg-light bg-opacity-25` + `text-uppercase fs-xxs` 表头；行结构逐列对齐（勾选框 / `link-reset` 订单号 / 日期+弱化时间 / `.avatar avatar-sm` 客户块 / 金额 / `ti-point-filled` 付款状态 / `badge-soft-*` 订单状态 / 支付方式 / 圆形浅色图标操作钮）；行携带 `data-status`/`data-paid` 供筛选精确匹配。
- **`xfadmin.js` 新增 `xftable` 模块**（对标 INSPINIA `custom-table.js` 的 `data-table-*` 体系）：前端搜索(防抖)/下拉筛选/分页(省略号折叠)/每页条数/全选(仅可见行)/批量删除/单行删除/统计信息，事件全委托。静态数据表格从此具备完整搜索筛选交互；服务端大数据量场景仍走 DataTable(`ajax`+`server_side`+`filter_bar`)。

### 验证
- 全量 `php -l` / `node --check` 0 错误；regression 新增第 14–16 组（Gallery 结构 / Orders 结构+接线 / 裸头像全源码扫描）**ALL PASSED**；smoke ALL PASSED；demo 5 页 HTTP 200、0 PHP 错误。

---

## 本轮：组件与 INSPINIA v4.1.0 样式对齐 · 枚举式审计（P1 基础）

### 根因（为何"与后台模板不一致"）
1. 组件用了"臆造类名"（`table-centered`/`search-box` 在 INSPINIA 中根本不存在）；
2. `Avatar` 未用 INSPINIA 规范 `.avatar` 包裹结构（尺寸类挂错元素 + 散落裸 `<img>`）；
3. 自定义 xf-* 组件（画廊/看板/邮件/嵌套/瀑布/日历）CSS 取值偏离 INSPINIA。

### 已完成（P1）
- **新建 `docs/STYLE_ALIGNMENT.md`**：枚举式（CSS/JS/数据 三层）对照审计 + 12 组件对照表 + 7 阶段执行计划 + 验证方法。直接回应"逐一对比 + 完善文档"。
- **`UI/Avatar.php` 重写**：严格对齐 INSPINIA——图片/文字均包 `<span class="avatar avatar-{size}">`，尺寸类挂包裹元素；支持 size/variant/soft/rounded/group，输出 `alt` 防 XSS。强中文注释。
- **`Data/CompanyCard.php` / `Data/ContactCard.php`**：裸头像（`<img class="avatar-lg">` / `<img width=64 height=64>`）改为规范 `.avatar` 包裹，消除"头像不一致"。`Clients`/`Customers` 经核查已为正确结构。
- **测试 `tests/regression.php` 新增第 13 组**：断言 Avatar 输出 `.avatar avatar-md` 包裹、外链解析、文字浅底缩写、分组 `.avatar-group`，防回归。
- 全量 `php -l` 0 错误；smoke + regression **ALL PASSED**；demo 7 页 HTTP 200、0 PHP 错误。

### 关键结论（DataTable 搜索/筛选）
用户点名"table 缺乏前后台搜索/筛选、缺自定义搜索表单项"。经核查能力**已具备**：`filter_bar`（text/select/range/date/daterange/number/checkbox/radio/multiple）+ `ajax`+`server_side`（JS 接线 `xfadmin.js` `register('datatable')` 已实现防抖/重置/重载）。后续 P6 在 demo `tables` 页增加完整 `filter_bar` 示例使其可见。

### 待续（P2–P7，见 STYLE_ALIGNMENT.md）
P2 客户/公司/联系人/评论/聊天/顶栏/侧栏头像统一改用 Avatar；P3 画廊+订单/发票表格取值对齐；P4 看板+邮件中心；P5 Nestable/Masonry/Calendar 补齐；P6 DataTable 列筛选/导出/密度 + demo 示范；P7 其余组件头像与卡片对齐 + 全量中文注释补强。

---

## 本轮：demo / 框架集成层 / CSS 覆盖率排查与修复 + 测试扩充

### 关键缺陷修复
- **demo `/widgets` 路由 500（HIGH）**：`demo/index.php` 的 `match` 分支 `require pages/widgets.php`，
  但该文件不存在；侧边栏「组件展示」与「系统」子菜单共 5 处链接指向 `/widgets`，点击即 fatal。
  新建 `demo/pages/widgets.php`（Alert / Badge / Button / Progress / Pagination / Rating / Tabs /
  Accordion / Timeline / Stepper 组件展示页）。已实测全部 7 个 demo 路由 HTTP 200、0 PHP 错误。
- **demo 资产服务加固（LOW→已修）**：`demo/router.php` 与 `demo/index.php` 内嵌资产服务原以
  `str_contains($rel,'..')` 为唯一防护，且 MIME `default => octet-stream` 会输出任意扩展名文件。
  改为：扩展名白名单（未知扩展一律 404）+ `realpath()` 包含性校验（防符号链接/规范化差异越界）；
  修正 `woff` MIME（原误标 `font/woff2`）、补 `webp`/`mjs`/`pdf`。实测穿越与 `.php` 请求均 404。
- **CSS 覆盖率补缺（MED）**：全量比对「组件发出的 xf-* 类 vs xfadmin.css 定义」，补上仅有的两个
  真实缺口——`.xf-article` 根容器排版（行高/段距/图片自适应圆角）与 `.xf-gallery` 根容器定位。
  JS 侧选择器经全量核对无死选择器/拼写错位。

### 已核实为正确（无需改动）
- Laravel `AssetController`（白名单 + realpath + ETag/304）、`XfAdminServiceProvider`、ThinkPHP
  `Service`/`PublishCommand` 实现规范；demo 图片引用全部存在；组件选项名与 demo 用法全部匹配；
  `helpers.php` 均有 `function_exists` 守卫。

### 测试扩充（tests/regression.php 新增 3 组 11 项断言）
- `XfAdmin::img()`：外链/data URI 原样、空串返回空、相对路径解析 `images/`、首斜杠归一、与
  `Component::img` 行为一致。
- demo 路由完整性：`match` 引用的页面文件必须全部存在；菜单本地链接必须都有对应路由（防再次
  出现「菜单指向不存在页面」）。
- CommentThread：空头像不输出空 `src`、渲染首字母占位；有头像走 `images/` 解析。
- 全量 `php -l` 通过；smoke + regression **ALL PASSED**。

## 本轮：全面错误 / 异常 / 健壮性排查与修复 + 能力扩展

### 关键缺陷修复
- **app.js 致命崩溃（HIGH）**：`App.init()` 首行裸引用 `lucide.createIcons`，而 `lucide` 未加载时
  `typeof lucide.createIcons` 直接抛 `ReferenceError`，导致 `App.init()` 整段失败（popover / tooltip /
  复制按钮等全部失效）。改为 `typeof lucide !== 'undefined'` 守卫，缺失时安全跳过。
- **xfadmin.js 重复弹窗（MED）**：DataTables `error.dt` 同时绑定原生事件与 jQuery 事件，各弹一条 toast，
  出错时弹两条。保留原生事件弹 toast，jQuery 分支仅做 `console.warn`，消除重复。
- **xfadmin.js 清理（LOW）**：移除已废弃的 lucide 增量渲染残留分支（图标已统一为 Tabler `ti`）。
- **CommentThread 破图（MED）**：头像为空时仍渲染空 `src` 破图，改为首字母占位 div；图片统一走
  `$this->img()` 解析，兼容 http(s)/data URI 与空值。
- **InvoiceCreate 空键告警（MED）**：`from`/`to` 缺省时 PHP 8 报「访问 null 偏移」。强转 `(array)` 兜底。
- **Select 占位失效（MED）**：多选场景下 `placeholder` 被注入插件配置却无对应空白 `<option>`，占位不显示。
  仅在单选时注入插件配置。
- **chart-echart-geo-map.js 引用错误（MED）**：iceland 散点图 `selectchanged` 回调引用未定义变量
  `option` → `ReferenceError`。将配置对象赋给 `option` 变量供回调引用。
- **misc-pdf-viewer.js 空守卫（LOW）**：`page_num` / `page_count` 元素缺失时 `renderPage` 抛错，加 null 守卫。
- **apps-chat.js 注入风险（LOW）**：用户名渲染由 `innerHTML` 改为 `textContent`，避免潜在 HTML 注入。

### 系统性健壮性增强
- **新增静态 `XfAdmin::img(string $path)` 助手**（与 `Component::img()` 行为一致）：将 36 个组件内
  直接拼接 `XfAdmin::asset('images/'.ltrim($path))` 的调用统一改为 `XfAdmin::img($path)`，并保留
  `\zxf\XfAdmin\XfAdmin` 完全限定前缀以确保各命名空间下可解析。相对路径输出不变，**新增**对
  `http(s)://`、`data:` 绝对地址的原样透传，修复「用户传入外链 / 内联图时图片 404」的功能缺陷。
- 全量 `php -l` 通过；`tests/smoke.php` 与 `tests/regression.php` **ALL PASSED**。

## 本轮：图片 / 头像尺寸一致性修复 + 组件拆分 + 文档完善

### 图片 / 头像展示尺寸与后台模板对齐（重点）

- **根因**：`xfadmin.css` 全局 `img { max-width:100%; height:auto }` 中的 `height:auto`
  **会覆盖** `<img>` 的 `height="N"` 表现属性（HTML 表现属性优先级最低）。凡是用 `width`/`height`
  属性、却又未加内联高度 / `object-fit` 的图片，在非方图源下被拉成原始比例，导致与 INSPINIA 模板尺寸错位。
- **修复（21 处组件内图片）**：为 `TeamMember` / `ProductDetails` / `MailList` / `ActivityFeed` / `CommentThread` /
  `BlogArticle` / `ProfileHeader` / `BlogList` / `OrderDetails` / `ContactCard` / `ProjectDetails` / `ChatBox` /
  `Testimonial` / `ReviewList` / `AuthPage` / `Topbar` / `Chip` 等组件中的头像 / 缩略图补上内联精确尺寸
  `style="width:Npx;height:Npx;object-fit:cover"`，确保渲染像素与预期严格一致。
- **Logo 变形修复**：独立页（404 / 500 / auth / coming-soon / maintenance / lock / landing）的宽 logo
  （142×40）因默认 `object-fit:fill` 被横向挤压。扩展 `.logo-dark/.logo-light/.auth-brand img` 规则为
  `height:26px; width:auto; object-fit:contain`，消除挤压。
- **顶栏用户头像对齐**：由 32px 改为 `avatar-md`（36px），与侧栏用户头像标尺一致。
- **防御性增强**：`xfadmin.css` 增加 `img[width][height] { object-fit: cover; }` 兜底，并补充「`height:auto` 陷阱」
  注释，说明固定尺寸图片必须由组件显式输出内联尺寸或挂 `.avatar` 尺寸类。
- **验证**：Playwright 全量审计 **154 个渲染页、5330 张图片 → 破图 0、变形 0**；头像渲染像素
  （avatar-xs=24 / sm=32 / md=36 / xl=48 / xxl=80）与 INSPINIA 标尺逐项一致。

### 新增组件（继续拆分，注册表 134 → 136）

- `article`（文章阅读页，对应 article.html）：标题 / 元信息 / 封面 / 作者块 / 正文 / 引用 / 标签 / 相关文章。
- `projectActivity`（项目动态时间线，对应 project-activity.html）：纵向时间线展示「谁 + 做了什么」，内嵌操作者头像。
- （上轮已拆分 `companies` / `productCategories` / `productAdd` / `sellerDetails`）
- 全部接入 wsf `DemoCatalog` 演示目录，组件渲染校验 **OK=136 / FAIL=0**、`validate_demos` 模板 **15/0**。

### 注释与文档

- `XfAdmin.php` 13 个公共方法全部补齐详细中文 docblock（参数 / 返回值 / 异常 / 示例）。
- 新增组件均带完整中文 docblock（配置项、示例、与 INSPINIA 页面对应关系）。
- `README.md` / `docs/components.md` / `docs/components-reference.md` 组件计数更新为 **136**；
  `components-reference.md` 新增 6 个组件条目与「图片 / 头像尺寸规范」附录（防回归）。

---

## 重要修复（按钮类型缺失导致全表崩溃）

- **根因**：`buttons.colVis.min.js` 未随包发布，`colvis` 按钮类型在 DataTables 中未注册；`refresh`/`fullscreen` 使用的 `xfButton` 基础类型也从未注册。任意含 `colvis`/`refresh`/`fullscreen` 的表格在 `new DataTable()` 时抛出 `Cannot extend unknown button type`，导致该表初始化中断、无法渲染/筛选/刷新（演示中所有表格默认都带这两个按钮，故「全部表格异常」）。
- **修复**：在 `datatable` 初始化器内注册缺失的 `colvis`（自实现列显隐下拉菜单，纯前端、零依赖）与 `xfButton`（空基础类型，具体行为由刷新/全屏处理器接管）；`new DataTable()` 包 `try/catch`，单表异常不再中断其余组件初始化。
- **StatCard 响应式**：新增 `width` 选项（`['sm'=>6,'xl'=>3]` 生成 `col-sm-6 col-xl-3` 列包裹 + 卡片 `h-100`），仪表盘统计卡片改为响应式网格排版。
- `tests/smoke.php` 新增 StatCard 响应式列宽回归断言。

---

## 重要变更（v1.0.0 第二阶段维护更新）

本批更新以「消除 DataTable Ajax 原生报错、补齐富单元格与交互、完善导航与多标签表单」为目标，所有能力均在**包内完成**，使用方只需提供数据与最小接线代码。

### 新增：DataTables 服务端处理 `DataSet`

- 新增 `zxf\XfAdmin\Support\DataSet` 与门面方法 `XfAdmin::dataResponse($rows, $params, $options)`，统一生成 DataTables serverSide 协议
  （`draw` / `recordsTotal` / `recordsFiltered` / `data`）。全局搜索、列搜索、自定义 `filters`、多列排序、分页、行 `transform` **全部在包内完成**。
- 双管线：数组数据 / Laravel 查询构造器（鸭子类型识别 `count`/`forPage`/`get`，不强依赖 Laravel）。
- 全面容错：兼容 `ConvertEmptyStringsToNull` 把 `search[value]` 转为 `null`、参数为数组/标量混杂、字段缺失等场景，绝不 500；`length` 超上限自动收敛到 1000。
- 前端 `dataTable` 服务端模式默认 `errMode: 'none'` + `error.dt` 以 toast 提示，彻底消除 `DataTables warning: table id=xxxx - Ajax error` 原生弹窗。

### 新增：富单元格渲染器体系

- `dataTable` 列支持 19 种单元格渲染器：`text` / `input` / `copy` / `ip` / `switch` / `tags` / `color` / `image` / `avatar` /
  `progress` / `bool` / `link` / `code` / `datetime` / `money` / `truncate` / `rating` / `icon` / `view`，以及 `actions` 操作栏。
- 可编辑输入框（`input`）与状态开关（`switch`）在前端通过事件委托自动 POST 指定 URL，失败回滚；操作栏支持
  图标按钮、下拉菜单、`confirm` 确认、`ajax` 提交、整行复制与自定义事件。`XFAdmin.cellRenderers` 支持运行时扩展/覆盖。

### 新增：过滤工具栏 `filter_bar`

- `dataTable` 配置 `filter_bar` 后自动渲染 `select` / `text` / `date` / `radio` 筛选控件，变更后前端自动拼接查询串并重载表格，
  并附带「重置」按钮。后端 `DataSet` 通过 `filters` 选项直接消费这些参数，无需手动接线。

### 新增：Tabs 多标签一次提交

- `Tabs` 组件新增 `footer`（tab-content 下方的公共区域，如统一提交按钮）与 `form`（用 `<form>` 包裹全部面板 + footer，支持 `ajax`
  自动挂 `data-xf="form"`），实现「多标签、一次提交」。每个 `item` 支持 `badge` 标记。

### 新增：菜单箭头与徽标

- 侧边栏含子菜单的项自动追加 `<span class="menu-arrow">` 小箭头标记。
- 菜单项 `badge` 支持 `['text' => '谨慎', 'class' => 'bg-warning']`，默认 `rounded-pill` 外观（`pill => false` 可关闭）。

### 新增：CSRF 自动注入与前端请求封装

- `Page` 在 `csrf` 选项开启（或检测到 `csrf_token()` 函数）时自动注入 `<meta name="csrf-token">`。
- 前端 `XFAdmin.request` 封装 `fetch`，自动携带 CSRF、解析 JSON、失败 toast；`XFAdmin.copyText` / `confirm` / `dialog` /
  `viewRow` / `reloadTable` 等便捷 API 一并提供。

### 文档

- [表格](../04-advanced-guide/03-datatable.md) 补充：服务端 `DataSet`/`dataResponse`、`filter_bar`、富单元格渲染器总表与操作栏用法。
- [扩展组件](../02-core-architecture/07-extending.md) 补充：前端交互事件（`xf:action` / `xf:switch` / `xf:cell-input` / `data-xf-event` / `xf:copy`）、
  单元格渲染器扩展与 `XFAdmin` API 速查。
- [组件详细参考](07-components-reference.md) 补充 Tabs（footer/form/badge）与 Menu（箭头/徽标）条目。

### 测试

- `tests/smoke.php` 新增 `DataSet` 服务端处理、`XfAdmin::dataResponse`、Tabs（footer/form/badge）、Menu（箭头/徽标）、
  DataTable（filter_bar/富单元格）的回归断言，全量冒烟通过。

---

## 重要变更（v1.0.0 维护更新）

本批更新以“与 Composer 包名 `zxf/xfadmin` 完全一致、并修复资源加载”为目标：

### 命名空间统一为 `zxf\XfAdmin`

- 所有 PHP 类由旧的 `XfAdmin\` 前缀迁移至 `zxf\XfAdmin\`（与包名对齐）。
- 门面别名 `XfAdmin` 保持不变；Laravel 下仍用 `XfAdmin::xxx()`，原生 PHP / ThinkPHP 下用
  `use zxf\XfAdmin\XfAdmin;` 后同样 `XfAdmin::xxx()` 调用。
- Composer 自动发现配置同步更新：`extra.laravel.providers` → `zxf\XfAdmin\Laravel\XfAdminServiceProvider`、
  `extra.laravel.aliases` → `zxf\XfAdmin\Laravel\Facades\XfAdmin`、`extra.think.services` → `zxf\XfAdmin\ThinkPHP\Service`。

### 资源路径前缀改为 `/zxf/xfadmin`

- 默认 `assets_url` 由 `/vendor/xfadmin` 改为 `/zxf/xfadmin`。
- Laravel 资源发布目标 `public/zxf/xfadmin`，ThinkPHP `php think xfadmin:publish` 同样输出到 `public/zxf/xfadmin`。
- 旧的 `vendor/xfadmin` 前缀不再使用。

### 修复：演示资源全部 404

- `demo/index.php` 现在在脚本内直接自托管 `/zxf/xfadmin/*` 请求（映射到 `resources/assets`，带正确
  Content-Type 与缓存头），无需手动发布即可在浏览器正常加载 CSS/JS。
- `demo/router.php` 同步适配新前缀，并增加路径穿越（`..`）防护。

### 修复：Laravel 项目中所有 JS/CSS/图片资源 404

- 根因：Laravel 应用没有像 `demo/index.php` 那样的自托管拦截，资源仅在执行
  `vendor:publish --tag=xfadmin-assets` 发布到 `public/zxf/xfadmin` 后才可达；未发布时
  `/zxf/xfadmin/*` 请求进入 Laravel 路由却无匹配项，导致全部 404。
- 新增 `zxf\XfAdmin\Laravel\AssetController` 与 `XfAdminServiceProvider::boot()` 中的自动托管路由：
  请求到达时若 `public/zxf/xfadmin` 不存在对应静态文件，自动从包内 `resources/assets` 流式返回
  （带正确 Content-Type 与缓存头，含路径穿越 `..` 防护），**实现 Laravel 开箱即用、无需发布**。
- 已发布的静态文件由 Web 服务器直接服务、路由不命中；仅发布部分资源时，缺失文件自动回退到包内，无需重新全量发布。
- 控制器参照 `zxf/trace` 的 `AssetController` 实现强化：
  - 采用「控制器方法」而非闭包路由，确保 `route:cache` / `optimize` 能安全序列化（避免递归序列化
    应用容器导致内存耗尽）；
  - 路由层 + 控制器层**双重扩展名白名单**，仅放行静态资源（css/js/svg/png/jpg/gif/ico/json/
    map/woff/woff2/ttf 等），杜绝 `.php` 等被当作资源输出；
  - 新增 **ETag + 304 Not Modified** 与 **Cache-Control: max-age=31536000**（1 年）强缓存。
- ThinkPHP 暂无自动托管路由，仍需 `php think xfadmin:publish`。

### 修复：插件样式在 head 之后丢失

- 根因：组件在**渲染期**（`render()` 内）才登记插件 CSS，而 `head()` 通常在渲染前输出，导致这部分 CSS
  被静默丢弃（DataTables、Select2、FullCalendar 等插件样式失效）。
- 修复：`scripts()` 现在兜底补输出 `head()` 之后注册的 CSS / 内联 CSS，确保样式始终生效。

### 全面审计：资源注册与组件功能

- **资源可达性验证**：脚本化渲染全部 6 个 demo 页面，提取其中引用的每个 `/zxf/xfadmin/*` 资源 URL，
  逐一比对 `resources/assets` 物理文件，确认 **0 个 404**（home 35 / forms 63 / tables 78 / charts 83 /
  login 60 / error404 61 个资源全部可达）。`Assets::PLUGINS` 注册的 94 个 css/js 文件也全部存在，
  各组件 `assets()` 声明的插件键均与 `PLUGINS` 表一一对应，无静默丢失。
- **组件渲染验证**：对全部 **99 个具体组件**逐一 `render()`，无致命错误 / 异常（仅抽象基类 `Component`
  因不可实例化被跳过）。`page` / `authPage` / `errorPage` 整页骨架、`DataTable` / `Select` / `TreeView` /
  `ApiKeys` 等数据组件、`Html` 转义助手（ENT_QUOTES + `Html::scriptJson`）均通过审计，无 XSS 注入点。
- **修正文档示例中的无效图片路径**：`BlogList` 示例由 `images/blog/1.jpg` 改为真实存在的
  `images/blog/blog-1.jpg`，`Gallery` 示例由 `images/01.jpg` 改为 `images/gallery/1.jpg`，避免文档
  复制即 404。

### 新增：组件详细参考文档

- 新增 [组件详细参考](07-components-reference.md)：由代码反射自动生成，覆盖全部 99 个组件，逐项列出
  别名、用途、输入参数（数据）、前端控件（`data-xf`）与可复制用法示例，并在顶部说明数据输入 / 输出通用约定。
- [组件总览](../03-component-reference/00-overview.md) 顶部新增「数据输入与输出约定」，并链接到详细参考；[README](../README.md)
  文档目录同步新增条目。

---

## v1.0.0

首个正式版本。

### 新增

- **99 个组件**：覆盖布局与页面、导航、栅格、卡片与统计、表格、表单、图表与地图、UI 组件、
  业务/数据组件、杂项共 10 大类，完整映射 INSPINIA v4.1.0 后台约 220 个页面。
- **框架集成**：
  - Laravel 11 / 12：自动注册服务提供者、门面 `XfAdmin`、Blade 指令，支持资源与配置发布。
  - ThinkPHP 8：自动注册服务与助手函数，提供 `xfadmin:publish` 命令发布资源。
  - 原生 PHP：独立 `demo/` 演示，无需框架即可使用。
- **资源去重机制**：组件声明自身依赖，同一资源在单页内最多加载一次；`head()` 输出 CSS + 主题配置，
  `scripts()` 输出 JS + 初始化。
- **离线优先**：所有第三方插件（jQuery、Bootstrap 5、DataTables、ApexCharts、ECharts、Tagify、
  FullCalendar、pdf.js、GLightbox、SweetAlert2、Shepherd 等）随包内置，不请求外网。
- **门面全局方法**：`config()` `page()` `component()` `extend()` `has()` `componentList()`
  `version()` `asset()` `head()` `scripts()` `html()`，以及常量 `XfAdmin::VERSION`。
- **组件别名**：`dateRange` / `dateRangePicker`、`clipboard` / `clipboardButton` 互为别名。

### 安全

- 所有动态文本默认经 `Html::e()`（`ENT_QUOTES`，UTF-8，不二次编码）转义。
- 内联 `<script>` 中的 JSON 经 `Html::scriptJson()`（`JSON_HEX_TAG` / `JSON_HEX_AMP` 等）转义，
  防止 `</script>` 注入与存储型 XSS。
- 属性值统一通过 `Html::attrs()` 转义；前端 `xfadmin.js` 对用户输入再做 `escapeHtml()` 二次转义。
- 文档化可信边界：[安全与转义规范](../02-core-architecture/04-security.md)。

### 文档

- `README.md` 组件速查、快速开始、核心概念与完整文档索引。
- `docs/` 下 10 篇专题文档（组件总览、布局、表格、表单、图表、资源、安全、扩展、ThinkPHP、页面映射）。

### 已知约束

- 不兼容 IE（依赖 Bootstrap 5 与现代 DOM API）。
- 主题切换依赖浏览器端 `localStorage`，SSR 场景需在服务端读取并预置。
