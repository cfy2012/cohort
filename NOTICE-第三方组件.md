# 第三方组件声明 / Third-party notice

本仓库的安装包（Release 里的 `Cohort-Setup-*.exe`）在开启离线打包时，可能包含下列第三方组件。
它们**不属于本项目的 MIT 许可范围**，版权与许可归各自权利人。

## 1. LM Studio

- 组件：`lms/LM-Studio-Setup.exe`（官方 Windows 安装器，原文件未修改）
- 来源：官方下载页 <https://lmstudio.ai/download>（`https://lmstudio.ai/download/latest/win32/x64`）
- 许可：<https://lmstudio.ai/terms>
- 用途：安装后在本机运行本地大模型推理服务，Cohort 通过它的本地 OpenAI 兼容接口（`127.0.0.1:1234`）调用
- 本项目**没有**修改、破解、去签名、二次打包其内部文件；静默安装仅使用安装器自带的 `/S /D=` 参数

## 2. Qwen2.5 GGUF 模型

- 组件：`models/Qwen2.5-*-Instruct-Q4_K_M.gguf`
- 来源：Hugging Face 官方仓库 <https://huggingface.co/Qwen>（国内镜像 `hf-mirror.com`）
- 许可：Apache License 2.0（各仓库随附）
- 用途：课堂教学的本地问答与分析，纯本机推理，不上传任何数据

## 处理原则（"官方找上来怎么办"）

1. **不狡辩、先下架**：收到权利人（LM Studio 团队 / 模型作者）或 GitHub 的异议，第一时间删除对应 Release 资产与仓库内文件，公开说明一句，不拖。
2. **不改动原件**：只做"原样搬运 + 静默安装参数"，不修改二进制、不改变许可声明、不剥离版权信息。
3. **不商业化**：项目 MIT 免费，不对这些组件收费、不提供付费分发、不挂广告。
4. **不声称合作**：任何文档、页面、安装向导里都不写"官方合作/官方授权"。
5. **可回退**：删除 `pack/lms`、`pack/models` 后重新构建，即得到不含任何第三方二进制的最小安装包；运行时自动改用官方在线安装脚本。
6. **用户自选**：安装向导里 LM Studio 与模型是**可取消勾选**的组件，不勾就不装。

## 如何自行获取（不通过本仓库）

```
# LM Studio 官方安装器
https://lmstudio.ai/download/latest/win32/x64

# 或引擎（无 GUI）
powershell -c "irm https://lmstudio.ai/install.ps1 | iex"

# 模型
https://huggingface.co/Qwen/Qwen2.5-1.5B-Instruct-GGUF
```

## 怎么联系我（权利人异议通道）

按优先级，任选一条，都会看到：

1. **开 issue（最快，推荐）**
   <https://github.com/cfy2012/cohort/issues/new?title=%5Bthird-party%5D%20>
   标题已经预填好 `[third-party]`，正文写清楚要移除哪个组件/哪个 Release 就行，不用长篇。
2. **已有 issue 里点名**
   在仓库任意 issue 里 `@cfy2012`，我看到会回。
3. **GitHub 主页**
   <https://github.com/cfy2012> —— 我只有这一个公开身份，没有小号，也没有别的分发渠道。

收到后的动作是固定的：**24 小时内**删掉对应 Release 资产 + 仓库内文件，在 Release 说明里写一句"应权利人要求移除"，不解释、不争辩、不私下拉扯。

> 如果用的是 GitHub 默认设置，issue 会发到账号绑定邮箱；担心漏看的话，仓库右侧 Watch → All Activity 打开即可。
> 需要邮件或其它正式函件渠道，在 issue 里留一句，我会另行提供。

联系与异议：在本仓库开 issue（标题前缀 `[third-party]`），24 小时内处理。
