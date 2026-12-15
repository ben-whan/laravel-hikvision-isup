# Laravel Hikvision ISUP

在 Laravel 中获取摄像头预览地址、抓取 JPEG、开启和结束双向对讲。设备可以通过局域网直连，也可以由已有的 ISUP 媒体网关接入。

| 功能 | 摄像头直连 | ISUP 网关 |
| --- | --- | --- |
| 预览 | 返回 RTSP 主码流或子码流地址，交给 VLC 或媒体服务播放 | 配套网关返回 MJPEG 地址，可用浏览器的 `<img>` 直接播放 |
| 截图 | 通过 ISAPI 和 HTTP Digest 读取当前帧 | 读取配置的 JPEG 接口 |
| 对讲 | 需要媒体网关 | 建立会话，通过 WebSocket 收发音频，按会话结束 |

配套的开源网关负责设备注册、视频解码和 G.711 对讲转码。浏览器通过 Laravel 请求预览、截图和对讲会话，再用网关签发的短时地址接收画面、收发声音。真机运行所需的厂商 SDK 由部署方另行获取。[ISUP 媒体网关](https://github.com/ben-whan/hikvision-isup-gateway)

## 两个项目一起运行

准备 PHP 8.2+（ext-curl）、Composer、Node.js 22.9+ 和 FFmpeg。将两个仓库克隆到同一父目录，在网关仓库运行：

```sh
git clone https://github.com/ben-whan/laravel-hikvision-isup.git
git clone https://github.com/ben-whan/hikvision-isup-gateway.git
cd hikvision-isup-gateway
npm ci
composer install --working-dir=examples/laravel
npm run demo:laravel
```

打开 [Laravel 联调页](http://127.0.0.1:8080)。点击「预览」「截图」查看模拟摄像头画面，戴耳机点击「开始对讲」可听到网关返回的回声。启动器自动生成两端共用的临时令牌，Ctrl+C 结束两个服务。`npm run test:laravel` 在临时端口自动验证这条链路。

## 安装

需要 PHP 8.1 或更高版本、ext-curl 和匹配当前 Laravel 版本的 PHP 运行环境。通过 GitHub 的 main 分支安装：

```sh
composer config repositories.hikvision vcs https://github.com/ben-whan/laravel-hikvision-isup
composer require ben-whan/laravel-hikvision-isup:dev-main
php artisan vendor:publish --tag=hikvision-cameras
```

服务提供者由 Laravel 自动发现。默认设备名为 `front`。多设备部署可以在 `config/hikvision-cameras.php` 的 `devices` 中按名称添加设备。

## 直连预览与截图

```dotenv
CAMERA_ORIGIN=https://camera.example
CAMERA_RTSP_PORT=554
CAMERA_USERNAME=
CAMERA_PASSWORD=
```

在设备上启用相应协议，在部署环境中配置只具备所需通道权限的设备账号。先由应用验证当前用户的摄像头访问权限，再调用客户端：

```php
use BenWhan\Camera\Cameras;

$camera = app(Cameras::class)->device('front');
$rtsp = $camera->preview(channel: 1, substream: true);

return response($camera->snapshot(channel: 1), 200, [
    'Content-Type' => 'image/jpeg',
    'Cache-Control' => 'private, no-store',
]);
```

通道 1 的主、子码流分别为 `101`、`102`。RTSP 地址只含主机、端口和通道，设备凭证由播放器单独提供。网页预览可使用网关返回的 HLS 地址配合支持 HLS 的播放器。抓图能力与设备型号、固件、通道有关。[海康 RTSP 说明](https://supportusa.hikvision.com/support/solutions/articles/17000129064-how-do-i-get-my-rtsp-stream-) · [ISAPI 截图路径示例，第 72 页](https://www.hikvisioneurope.com/eu/portal/portal/Technical%20Materials/20%20HiWatch%20%26%20HiLook/01%20HiLook%20DE/Anleitung/NVR/HiLook_Anleitung_NVR_Lokal.pdf)

## 通过 ISUP 网关接入

使用配套网关时，Laravel 应用只需配置网关根地址和与网关 `GATEWAY_TOKEN` 相同的令牌。远端设备别名默认为 `front`，可通过 `CAMERA_GATEWAY_DEVICE` 设置。

```dotenv
CAMERA_GATEWAY_URL=https://gateway.example
CAMERA_GATEWAY_TOKEN=
```

下列分项地址适用于自定义网关，显式配置优先于根地址。已发布旧版 `config/hikvision-cameras.php` 的应用可继续使用原配置；要启用根地址简写，请将新版包配置中的 URL 默认值合并到应用配置，保留已有设备列表。

按能力配置地址。预览和截图分别优先使用对应的网关配置，其余走直连。下列域名与路径为示例。每台设备有独立配置，`{channel}` 和 `{stream}` 在发送前替换为通道号和码流号。

```dotenv
CAMERA_GATEWAY_PREVIEW="https://gateway.example/cameras/front/{stream}/playback"
CAMERA_GATEWAY_PREVIEW_FIELD=playback_url
CAMERA_GATEWAY_SNAPSHOT="https://gateway.example/cameras/front/{stream}/frame"
CAMERA_GATEWAY_TALK_OPEN="https://gateway.example/cameras/front/{channel}/talk"
CAMERA_GATEWAY_TALK_CLOSE="https://gateway.example/cameras/front/{channel}/talk/close"
CAMERA_GATEWAY_TOKEN=
```

| 调用 | 请求 | 网关成功响应 |
| --- | --- | --- |
| `preview()` | GET | JSON，如 `{"playback_url":"https://media.example/front/index.m3u8"}` |
| `snapshot()` | GET | JPEG 字节，最多 16 MiB |
| `openTalk()` | POST | JSON，如 `{"session_id":"sample-1","websocket_url":"wss://media.example/talk/sample-1"}` |
| `closeTalk($sessionId)` | POST，JSON 请求体 `{"session_id":"sample-1"}` | HTTP 204 或其他 2xx |

网关应使用非 2xx 表示失败。Laravel 端设置 3 秒连接超时和 12 秒请求超时，禁止 HTTP 重定向。网关令牌仅随服务端请求发送。媒体网关需要为浏览器签发短时、限定设备和会话的播放或音频地址。应用负责设备授权，并在服务端关联用户、设备、通道和会话；结束对讲时使用同一通道。网关应在断连或超时后回收会话。[海康 ISUP 功能说明](https://enpinfo.hikvision.com/hkwsen/unzip/20230410194813_20373_doc/GUID-486047D9-64D6-4E5E-B816-442AEFEFD8FD.html)

## 浏览器双向对讲

将 `examples/intercom.mjs` 和 `examples/pcm-capture.js` 放在应用同一静态目录。从用户点击事件调用以下代码。两个回调对接应用自己的已认证 Laravel 路由，分别调用 `openTalk()` 和 `closeTalk()`。

```js
import { startIntercom } from './intercom.mjs';

const stop = await startIntercom(openAuthorizedSession, closeAuthorizedSession);
// 用户点击结束对讲时调用
await stop();
```

示例需要 HTTPS 或 localhost、麦克风授权和支持 AudioWorklet 的浏览器。每个上行 WebSocket 二进制消息为 20 ms 单声道 PCM，16 kHz、有符号 16 位、小端序。下行使用相同编码。设备使用 G.711 等其他编码时，由网关转码。生产网页应使用 WSS。

## 开发验证

```sh
composer install
composer test
```

测试通过模拟设备和网关检查请求、返回值和失败行为。真机验收时，分别检查主子码流是否可播放、JPEG 是否来自预期通道、对讲双向是否可听，以及断开后能否重新建立会话。

## 许可证

[MIT](LICENSE)。
