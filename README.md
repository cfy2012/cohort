# Cohort · 课堂 AI 助教

面向课堂的本地教学系统。教师机作为服务端，学生机通过同一网络接入。

- **教师端（Cohort 讲台）**：同时是服务端。单窗口程序，课堂、排课、网络、报表、AI 引擎、实验室、名单与设置均在同一个页面的页签内。
- **学生端**：填写地址、学号与姓名后进入课堂页面。页面上方是本节实验入口，下方是与 AI 助教的对话。
- **草纸物理实验室**：包含杠杆、凸透镜、伏安法、浮力四个实验，以及一间通用实验台（电学与光学器材可自由摆放、自由接线，读数按实际回路计算）。场景可导出为 `*.lab.json`，也可存入服务端列表，学生通过 `?lab=<id>` 直接打开。
- **语音输入**：文本输入处提供语音按钮，使用本机 whisper 模型识别，不联网、不上传；模型随安装包放在 `runtime/asr`。
- **安卓端（可选）**：`android/` 为 WebView 壳，一套代码生成两个 APK。`Cohort-讲台` 打开 `/teacher`，`Cohort-学生端` 填写地址与学号姓名后进入课堂，不需要浏览器地址栏。两者均为客户端，服务仍由教师机提供。

技术栈：PHP 后端、HTML/CSS/JS 前端、Caddy（HTTPS 与请求分发）、两个 C# 启动器，以及一个安卓 WebView 壳。不使用 Python 和数据库，数据以 JSON 文件存放。

## 排课时指定实验室

控制台「排课」中每节课可单独指定本节实验室：

| 选项 | 学生点「进实验室」的去向 |
|---|---|
| 不开放实验室 | 只有 AI 答疑，没有实验入口 |
| 自由实验台 | `/exp/lab?m=sandbox`，学生自由摆放 |
| 自定义 · <名字> | `/exp/lab?lab=<id>`，载入已保存的场景 |
| 内置 · <实验名> | `/exp/lab?m=<模块id>`，直接打开对应实验 |

## 快速开始

1. 到 [Releases](../../releases/latest) 下载安装包：

   | 安装包 | 安装位置 |
   |---|---|
   | `Cohort-Setup.exe` | 教师机，默认 `C:\Cohort`（无权限时退到用户目录） |
   | `CohortStudent-Setup.exe` | 学生机，默认 `C:\Program Files\CohortStudent` |

2. 教师端启动后打开 `https://<本机IP>/`，学生端填写该地址与学号姓名即可进入课堂。
3. 教师控制台入口为 `/admin`，默认口令在 `data/config.json`，首次使用请修改。

## 目录结构

```
web/           PHP 后端、前端页面与资源（路由在 public/index.php）
  app/         业务：路由处理函数、模型、教师/学生视图、AI 调用
  public/      入口与 assets（app.css / console.js）
experiments/   草纸物理实验室（仅 lab/：五个实验页签与通用台）
android/       安卓端 Gradle 工程（teacher / student 两个 flavor）
student/       学生端静态页面
launcher/      C# 启动器源码（教师端 / 学生端）
pack/          安装包构建脚本（Setup.cs）
runtime/       运行时（PHP / Caddy / 配置），不纳入源码仓库
data/          运行时数据（名单、课程、场次、笔记等），不纳入源码仓库
```

## 实验室 JSON

```json
{
  "v": 1,
  "name": "串联电路（测电流）",
  "items": [
    { "type": "battery", "x": 260, "y": 500 },
    { "type": "switch",  "x": 380, "y": 500, "params": { "closed": true } },
    { "type": "ammeter", "x": 480, "y": 480 }
  ],
  "wires": [[0, "+", 1, "a"], [1, "b", 2, "a"]]
}
```

`type` 支持 `battery / switch / ammeter / voltmeter / resistor / rbox / rheostat / bulb / wire / candle / lens / lensNeg / screen`；省略 `x/y` 时按网格自动摆放。细节见 `experiments/lab/README.md`。

## 许可

MIT，见 [LICENSE](LICENSE)。

## 第三方组件说明（LM Studio / 模型）

自 1.1.13 起，安装包可选择携带 LM Studio 官方安装器与 GGUF 模型文件，便于无外网环境一次安装完成。相关说明如下，另见 [NOTICE-第三方组件.md](NOTICE-第三方组件.md)：

1. **安装器原样分发，未做修改**：`LM-Studio-Setup.exe` 取自 LM Studio 官方下载页（`https://lmstudio.ai/download`），哈希与官方发布一致；未反编译、加壳或修改安装逻辑。
2. **模型原样分发**：Qwen2.5 系列 GGUF 来自 Hugging Face 官方仓库（通义千问团队，Apache-2.0），文件名与官方一致，除量化外未做改动。
3. **权利归属**：上述组件归各自权利人所有。本项目仅提供安装便利，不转授权、不商用、不收费，亦不代表官方背书。
4. **移除方式**：权利人如认为分发不当，可在 <https://github.com/cfy2012/cohort/issues/new?title=%5Bthird-party%5D%20> 提交 issue（标题已预填 `[third-party]`）。收到后 24 小时内移除对应构建产物，并在 Release 说明中注明。已下载的用户可删除 `pack\lms`、`pack\models` 两个目录，安装器会退回联网下载模式。公开身份仅有 GitHub 账号 @cfy2012。
5. **纯净化构建**：删除 `pack\lms` 与 `pack\models` 后运行 `pack\build.ps1`，生成的安装包不含第三方组件（体积约 130MB），行为与 1.1.12 一致。
6. **用途**：上述组件仅用于教学环境的本机推理，不上传、不再分发、不对外提供服务。

需要离线包时，运行 `powershell -ExecutionPolicy Bypass -File tools\fetch-offline.ps1` 获取组件，再运行 `pack\build.ps1` 打包。
