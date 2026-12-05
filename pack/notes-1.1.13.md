# Cohort 1.1.13 · 离线 AI 打包 + 第三方组件声明

## 安装包能带 AI 了
- `pack\lms\` 放 LM Studio 官方安装器，`pack\models\` 放 GGUF 模型，`pack\build.ps1`
  会把它们一起打进 Setup。装的时候勾着「LM Studio / 模型」，本地直接装，不再联网。
- 安装器不再只认固定文件名，`lms\` 下任意含 lm-studio/lmstudio 的 exe 都认。
- 静默装完会自动把 `lms.exe` 接到 `%USERPROFILE%\.lmstudio\bin\`，启动器能直接拉起 AI 引擎。
- 打包压缩从 `Compress-Archive` 换成 `ZipFile::CreateFromDirectory`（支持 >2GB、流式写）。
- 一键抓取：`powershell -ExecutionPolicy Bypass -File tools\fetch-offline.ps1 -Tiers lite`
  （6 线程分段下载 + 断点续传，默认只抓 1.5B 小模型）。

## 声明
- 新增 `NOTICE-第三方组件.md`，README 增加「捆绑第三方组件（LM Studio / 模型）的声明」：
  原件未改、不转授权、不商用、不声称官方合作、权利人异议 24 小时内移除、
  删掉 pack\lms 与 pack\models 即可回到纯净包。

## 打包
- `pack\lms`、`pack\models`、`pack\stage` 加入 .gitignore（大文件只走 Release 资产，不进 Git）。
- 没有离线组件时会跳过并在日志里说明，打出来仍是 ~134MB 的轻量包。

## 实时问答不再复读老师
- 老师追问时，模型有时把老师后面的话也编出来（回答末尾多一行「老师问：……」）。
  现在三层处理：提示词禁止写对话标签、请求带 stop 序列、返回后再砍掉「老师问/老师：」之后的内容。
