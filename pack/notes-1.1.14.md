# Cohort 1.1.14

## 这一版修的就是一个致命问题：APK 装不上

之前所有版本（1.1.0–1.1.13）的安卓包**没有签名**。
安卓会直接拒绝安装，报 `INSTALL_PARSE_FAILED_NO_CERTIFICATES`，手机上表现就是“解析软件包出现问题 / 安装包无效”。
跟手机型号、安卓版本、未知来源设置都没关系，是包本身不合法。

现在两个包都补齐了签名：

- `zipalign -p 4` 对齐
- APK Signature Scheme **v1 + v2** 双签（Android 7 到 15 都能装）
- `apksigner verify` 结果：`Verifies` / `Verification succesful`
- targetSdk 34，签名方案满足 Android 11+ 的强制要求

## 验收方式

不是“应该能装”，是真装过：
Android 13（API 33）模拟器上 `adb install` 返回 `Success`，`pm list packages` 能看到
`org.cohort.student` / `org.cohort.teacher`，启动后能正常进入登录页并连上老师电脑的服务。

## 版本

- versionCode **19**，versionName **1.1.14**
- Windows 端安装包不变，仍是 1.1.13（这一版只动安卓）

## 安全提醒

签名密钥库 `android/cohort-release.jks` 与 `android/keystore.properties` **不在仓库里**（已加入 .gitignore）。
以后发布必须用同一个 keystore，换密钥会导致老用户无法覆盖安装。
