# Toolbar

适用于 Typecho 1.3 的前台管理工具栏。登录后可进入后台、撰写文章、编辑当前内容、打开账户设置或退出；访客不会收到工具栏 HTML 或资源。编辑链接由 Typecho 生成，权限和保存仍由原生后台处理。插件不新增路由或数据表。

## 安装

把本目录放到 Typecho 的 `usr/plugins/Toolbar/`（注意大小写），再到「控制台 → 插件」启用 Toolbar。已有内置工具栏的旧版 tamshen 会继续使用自己的工具栏，插件不重复注入；换到拆分后的 tamshen 则由插件接管。

## 主题接入

- 主题只需在 `<head>` 调用 `$this->header()`，在 `</body>` 前调用 `$this->footer()`。插件用 Typecho 的 `Widget\Archive` Hook 加载自己的 CSS 和标记，不修改 Typecho 核心或主题模板。缺少 Hook 的主题不会显示完整工具栏。
- 有 JavaScript 时，工具栏移到 `body` 开头，默认留在正常文档流，不主动占据其他主题的固定导航位置。没有 JavaScript 时，仍可通过页脚输出的原生链接进入后台。
- 如主题愿意接管吸顶布局，可在自身 CSS 给 `:root` 设置 `--typecho-toolbar-placement: fixed`，并用 `var(--typecho-toolbar-offset, 0px)` 作为导航和滚动位置的额外偏移。插件已预留自身高度，不要再给正文增加同等 padding。工具栏按可用宽度铺开，左右保留对称的安全间距，不沿用主题正文的最大宽度。
- 原生 `<dialog>` 仅在编辑地址同源且浏览器支持时打开；不改变后台的嵌入保护。编辑器无法嵌入时用「新窗口打开」。主题可监听 `typecho-toolbar:before-open`、`typecho-toolbar:open` 和 `typecho-toolbar:close`，仅在自己的适配代码里暂停平滑滚动或关闭菜单。
- 登录页以外、带工具栏的前台响应会标记 `private, no-store`。外部 CDN/反代也应绕过登录用户的共享缓存，不要强制缓存带账户入口的 HTML。

## 在线更新

在「控制台 → 插件 → Toolbar → 设置」点击「检查更新」。插件通过 GitHub 正式发行直链读取同一标签下的 `update.json`，不调用 GitHub REST API。管理员确认后，更新器校验 ZIP 的 SHA-256，在站点公开目录之外解压，备份旧目录再替换；下载或解压失败不改动现版，不改插件启用状态和数据库。

Git 工作区、只读目录、独立挂载或缺少可用 PHP ZipArchive 的安装只支持检查版本，不会在后台覆盖源码。本地 Docker 的只读挂载通过宿主目录更新。缺少校验清单的发行版只能手动安装。

## 开发与发布

- `dev` 日常开发，推送和 PR 自动做语法检查、构建 ZIP 和更新回归测试，不发版。
- 发布前同步提高入口的 `@version` 和资源版本，再合入 `main`。GitHub Actions 自动发布 `v<版本>`，附带 `Toolbar-<版本>.zip` 和 `update.json`。已发布的版本不会覆盖。
- 安装包只包含运行文件和 README，不包含文档素材、测试、构建脚本或本机配置。

## 检查

```sh
php -l Plugin.php
node --check code/toolbar.js
node --check code/update-admin.js
php code/tests/update.php /path/to/typecho
```

浏览器建议同时用 Typecho 默认主题和 tamshen 检查启停、游客/登录、编辑其他作者文章的权限、手机宽度、原生链接降级及弹窗焦点恢复。
