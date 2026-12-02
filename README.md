# TypechoPro

**一个 Typecho 增强插件，两个可独立开启的模块。**

在前台直接编辑内容，为后台登录或文章评论加上本地 SVG 验证码。两项功能共用一个后台设置页和一套更新流程，不修改 Typecho 核心，也不新增数据表。

[功能一览](#功能一览) · [界面预览](#界面预览) · [安装与启用](#安装与启用) · [在线更新](#在线更新)

## 功能一览

| 模块 | 功能 | 使用方式 |
| :--- | :--- | :--- |
| **工具栏** | **快捷入口**：管理后台、撰写、编辑当前内容、账户与退出。 | 只对登录用户显示，宽度随视口调整。 |
| **工具栏** | **就地编辑**：直接在文章或独立页面打开 Typecho 原生编辑器。 | 遵循原生编辑权限；可关闭后继续编辑、保存后刷新预览，或在新窗口打开。 |
| **验证码** | **使用场景**：后台登录、文章评论，可单独开启或同时使用。 | 只开评论验证码时，后台仍走原生登录。 |
| **验证码** | **题型**：字母数字（4、5 或 6 位）、数学题，也可混合出题。 | 点击图片换题。本机生成，服务端校验；到期或验证一次后失效。 |
| **更新** | **版本管理**：在后台检查正式版、查看发行说明、在线安装。 | 安装前校验文件并备份旧版，不改动数据库里的插件设置。 |

两个模块默认关闭。在 **控制台 → 插件 → TypechoPro → 设置** 中按需开启，点击「保存设置」后生效。

## 界面预览

截图来自隔离演示站。前台以 tamshen 主题为例，点击任意截图可查看原图。

### 前台编辑工具栏

左侧是后台、撰写和编辑入口，右侧是账户与退出。工具栏随视口铺开，不受正文宽度限制。

<a href="docs/images/toolbar.webp"><img src="docs/images/toolbar.webp" width="860" alt="全宽工具栏位于文章页顶部，左侧是编辑入口，右侧是账户和退出"></a>

**在当前页编辑**：点击「编辑文章」打开 Typecho 原生编辑器，无需跳离文章页。

<a href="docs/images/editor.webp"><img src="docs/images/editor.webp" width="860" alt="前台编辑弹窗内的 Typecho 原生编辑器，顶部提供新窗口打开、刷新预览和关闭按钮"></a>

### SVG 验证码

**后台登录**：验证码位于密码下方，点击图片即可换题。

<a href="docs/images/login-captcha.webp"><img src="docs/images/login-captcha.webp" width="320" alt="Typecho 登录表单，密码下方是验证码输入框和 SVG 图片"></a>

**文章评论**：验证码位于评论表单内，开启评论验证不影响后台的原生登录。

<a href="docs/images/comment-captcha.webp"><img src="docs/images/comment-captcha.webp" width="680" alt="文章评论弹窗，提交按钮上方是 SVG 验证码"></a>

### 后台设置

两个模块各有独立开关，版本检查单独分区。开启验证码后可配置场景和题型；仅用数学题时不显示字母数字长度。

<a href="docs/images/settings.webp"><img src="docs/images/settings.webp" width="605" alt="TypechoPro 设置页，依次显示前台编辑工具栏、SVG 验证码以及版本与更新"></a>

## 安装与启用

| 步骤 | 操作 |
| :---: | :--- |
| 1 | 从 [GitHub Releases](https://github.com/Tamshen/Typecho-Plugin-TypechoPro/releases) 下载正式版安装包 `TypechoPro-<版本>.zip`。 |
| 2 | 将包内的 `TypechoPro` 目录放进 `usr/plugins/`，确认入口位于 `usr/plugins/TypechoPro/Plugin.php`，保留目录名大小写。 |
| 3 | 到 **控制台 → 插件** 启用 TypechoPro，再进「设置」开启需要的模块并保存。 |

**运行环境：** Typecho 1.3.0 或更新版本。SVG 验证码需要浏览器启用 JavaScript 和 Cookie，服务器可写入 PHP Session；无需 GD 或外部验证码服务。工具栏在 JavaScript 不可用时保留原生后台链接。

**第一次开启登录验证码：** 保留当前已登录的后台窗口，在另一浏览器会话中确认能正常登录。如果登录路由已被其他插件占用，请先解除冲突；TypechoPro 不接管已有路由，也不迁移其他插件的设置。

<details>
<summary>无法登录时，如何从终端关闭验证码？</summary>

在 Typecho 根目录运行下面的命令，把最后的参数替换为站点根目录的绝对路径。此操作只关闭 TypechoPro 验证码，不影响工具栏。

```sh
php usr/plugins/TypechoPro/code/disable.php /absolute/path/to/typecho
```

</details>

## 在线更新

在设置页的 **版本与更新** 中点击「检查更新」。TypechoPro 通过 GitHub 正式发行直链读取同一标签下的 `update.json`，不调用 GitHub REST API。更新器只使用 PHP 默认临时目录（Linux 上通常为 `/tmp`），不需要指定插件暂存路径，也不会在站点上级目录创建暂存区。临时目录须位于网站公开目录之外，并与插件安装目录处于同一文件系统。

确认安装后，先验证 ZIP 的 SHA-256，再解压、备份并替换；下载或解压失败不会改动当前版本。旧版备份存放在 PHP 临时目录下的 `.typecho-pro-update-*` 私有目录，可能被系统自动清理。如需长期保留，请及时另存。

Git 工作区、只读目录、独立挂载或缺少可用 PHP ZipArchive 的环境只能检查，不能在线覆盖。发行版缺少校验清单时只能手动安装。

<details>
<summary>主题接入</summary>

- 在 `<head>` 调用 `$this->header()`，在 `</body>` 前调用 `$this->footer()`；评论验证码还需要主题提供标准评论表单。开启后建议用访客身份检查表单、验证码和提交。
- 工具栏默认留在文档流。主题需要吸顶时，可在根元素设置 `--typecho-toolbar-placement: fixed`，用 `var(--typecho-toolbar-offset, 0px)` 计算导航与滚动偏移；工具栏自行预留高度，关闭后不留顶部占位。
- 主题可监听 `typecho-toolbar:before-open`、`typecho-toolbar:open` 和 `typecho-toolbar:close` 协调菜单和平滑滚动。显示工具栏的页面和登录验证码页面不应被共享缓存。

</details>

<details>
<summary>开发与发布</summary>

`dev` 和 PR 自动构建并运行测试；`main` 的新稳定版本由 GitHub Actions 发布，附带 `TypechoPro-<版本>.zip` 和 `update.json`。发版前同步更新入口 `@version` 和资源版本。安装包不包含文档截图、开发测试或本机配置。

```sh
php code/tests/captcha.php
php code/tests/update.php /path/to/typecho
```

</details>
