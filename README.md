# laravel-hackle-message-api

> **비공식 패키지입니다.** 핵클(Hackle)이 만들거나 보증하지 않습니다.

[핵클 메시지 API](https://message-docs.hackle.io)로 문자(SMS · LMS · MMS)와 카카오 알림톡을 보내는
라라벨 알림 채널입니다.

[![tests](https://github.com/Daworks/laravel-hackle-message-api/actions/workflows/tests.yml/badge.svg?branch=master)](https://github.com/Daworks/laravel-hackle-message-api/actions/workflows/tests.yml)

## 기능

- 문자(SMS · LMS · MMS)와 알림톡(전문 · 템플릿) 발송
- 알림톡 실패 시 대체 문자 발송
- 예약 발송, 광고 문자의 야간 이연 발송
- 멱등키를 이용한 중복 발송 방지와 자동 재시도
- MMS 첨부 파일과 알림톡 이미지 업로드
- 발신번호, 카카오 발신 프로필, 알림톡 템플릿 조회
- 발송 결과 웹훅 수신(선택)

## 요구 사항

다음 조합을 CI에서 테스트합니다.

| 라라벨 | PHP | Guzzle |
| --- | --- | --- |
| 9.x | 8.2 | 7 |
| 10.x | 8.2, 8.3 | 7 |
| 11.x | 8.2, 8.3, 8.4 | 7 |
| 12.x | 8.2, 8.3, 8.4, 8.5 | 7 |
| 13.x | 8.3, 8.4, 8.5 | 7, 8 |

라라벨 9.x ~ 11.x는 지원이 끝난 버전이므로 Composer가 보안 권고를 이유로 설치를 막을 수 있습니다.

## 설치

```bash
composer require daworks/laravel-hackle-message-api
```

서비스 프로바이더는 자동으로 등록됩니다. 설정 파일은 필요할 때만 배포합니다.

```bash
php artisan vendor:publish --tag=hackle-message-config
```

## 설정

핵클 대시보드에서 다음 항목을 먼저 준비합니다.

- API 키 확인
- 라라벨 서버의 IP를 접속 허용 IP로 등록
- 발신번호 또는 카카오 채널 등록
- 캐시 충전

`.env`에 값을 추가합니다.

```dotenv
HACKLE_MESSAGE_API_KEY=your-api-key
HACKLE_MESSAGE_SMS_FROM=0200000000
HACKLE_MESSAGE_PROFILE_KEY=your-kakao-profile-key
```

| 환경 변수 | 기본값 | 설명 |
| --- | --- | --- |
| `HACKLE_MESSAGE_API_KEY` | | API 키입니다. 필수입니다. |
| `HACKLE_MESSAGE_SMS_FROM` | | 기본 발신번호입니다. 대체 문자에도 사용합니다. |
| `HACKLE_MESSAGE_PROFILE_KEY` | | 기본 카카오 발신 프로필 키입니다. |
| `HACKLE_MESSAGE_HTTP_CONNECT_TIMEOUT` | `5` | 연결 제한 시간(초)입니다. |
| `HACKLE_MESSAGE_HTTP_TIMEOUT` | `10` | 응답 제한 시간(초)입니다. |
| `HACKLE_MESSAGE_RETRY_TIMES` | `1` | 자동 재시도 횟수입니다. `0`이면 재시도하지 않습니다. |
| `HACKLE_MESSAGE_RETRY_MAX_WAIT` | `5` | 요청 한도를 넘었을 때 기다릴 최대 시간(초)입니다. |
| `HACKLE_MESSAGE_BASE_URL` | `https://message-api.hackle.io` | API 주소입니다. HTTPS만 사용할 수 있습니다. |

웹훅 환경 변수는 [발송 결과 웹훅](#발송-결과-웹훅)에서 설명합니다.

## 사용 방법

### 문자

```php
use Daworks\HackleMessage\Sms\SmsChannel;
use Daworks\HackleMessage\Sms\SmsMessage;
use Illuminate\Notifications\Notification;

class OrderReceived extends Notification
{
    public function via($notifiable): array
    {
        return [SmsChannel::class];
    }

    public function toSms($notifiable): SmsMessage
    {
        return (new SmsMessage)
            ->to($notifiable->phone)
            ->content('주문이 접수되었습니다.');
    }
}
```

```php
$user->notify(new OrderReceived);
```

메시지 하나에는 수신자를 한 명만 지정합니다. 여러 명에게 보낼 때는
`Notification::send($users, new OrderReceived)`를 사용합니다.

LMS는 제목이 필요하고, MMS는 JPG 첨부 파일이 1개부터 3개까지 필요합니다.

```php
(new SmsMessage)->type('LMS')->to($phone)->subject('주문 안내')->content($text);

(new SmsMessage)->type('MMS')->to($phone)->content($text)->file('photo.jpg', $path);
```

광고 문자는 `contentType('AD')`로 지정합니다. 본문은
[광고성 메시지 규격](https://message-docs.hackle.io/api/text-message#ad-message-rules)에 맞게 직접 작성합니다.
`deferAtNight()`를 함께 지정하면 야간(21:00~08:00)에 걸린 광고를 다음 08:00에 발송합니다.

### 알림톡

`via()`에는 `AlimTalkChannel::class`를 지정합니다.

```php
use Daworks\HackleMessage\AlimTalk\AlimTalkMessage;

public function toAlimTalk($notifiable): AlimTalkMessage
{
    return (new AlimTalkMessage)
        ->templateCode('order_complete')
        ->to($notifiable->phone)
        ->parameters(['이름' => '홍길동', '주문번호' => 'ORD-0001']);
}
```

`content()`를 지정하지 않으면 템플릿과 변수로 발송합니다. `content()`를 지정하면 완성된 본문을 보내는
전문 발송이 되며, 이때 본문과 버튼은 승인된 템플릿과 같아야 합니다.

```php
(new AlimTalkMessage)
    ->templateCode('order_complete')
    ->to($notifiable->phone)
    ->content('홍길동님, 주문이 완료되었습니다.')
    ->addButton(['type' => 'WL', 'name' => '주문 보기', 'linkMo' => 'https://example.com/orders/1']);
```

### 대체 문자

알림톡 발송이 실패했을 때 보낼 문자를 지정합니다. 대체 문자에는 수신번호를 지정하지 않으며,
광고 문자는 사용할 수 없습니다.

```php
$message->fallback(
    (new SmsMessage)->type('LMS')->subject('주문 안내')->content('주문이 완료되었습니다.')
);
```

### 예약 발송

```php
$message->setReserved('2026-12-31 09:00');
$message->setReserved(now()->addHours(2));
```

문자열은 한국 시간으로 읽으며, 두 번째 인자로 시간대를 바꿀 수 있습니다. 1분 이후부터 30일 이내의
시각만 예약할 수 있습니다. 핵클이 예약 조회 · 취소 API를 제공하지 않으므로, 취소가 필요하면
`messageKey`를 핵클에 전달해 요청합니다.

### 직접 발송과 조회

```php
use Daworks\HackleMessage\Facades\Hackle;

$response = Hackle::sms()->send((new SmsMessage)->to($phone)->content('안녕하세요.'));
$response->messageKey;

Hackle::sms()->senders();                                       // 발신번호 목록
Hackle::sms()->uploadFile('photo.jpg', $contents);              // MMS 파일 키

Hackle::alimTalk()->senderProfiles();                           // 카카오 발신 프로필 목록
Hackle::alimTalk()->templates(['reviewStatus' => 'APPROVED']);  // 템플릿 목록
Hackle::alimTalk()->template('order_complete');                 // 템플릿 상세
Hackle::alimTalk()->reviewHistories('order_complete');          // 템플릿 검수 이력
Hackle::alimTalk()->templateCategories();                       // 템플릿 카테고리 목록
Hackle::alimTalk()->uploadImage('photo.jpg', $contents)->url;   // 알림톡 이미지 주소
```

### 메시지 메서드

| 메서드 | 문자 | 알림톡 | 설명 |
| --- | --- | --- | --- |
| `to()`, `content()` | O | O | 수신번호와 본문입니다. |
| `setReserved()` | O | O | 예약 시각입니다. |
| `groupKey()` | O | O | 발송을 묶어 식별하는 키입니다. |
| `idempotencyKey()` | O | O | 멱등키입니다. 영문, 숫자, `-`, `_`로 64자까지 쓸 수 있습니다. |
| `from()`, `type()`, `subject()`, `contentType()`, `deferAtNight()` | O | | 발신번호, 종류, 제목, 광고 여부, 야간 이연입니다. |
| `file()`, `fileKey()` | O | | MMS 첨부 파일입니다. |
| `templateCode()`, `profileKey()`, `parameters()`, `fallback()` | | O | 템플릿 코드, 발신 프로필, 변수, 대체 문자입니다. |
| `title()`, `header()`, `item()`, `highlight()`, `representLink()`, `addButton()`, `addQuickReply()` | | O | 전문 발송에서만 사용합니다. |

## 발송 결과

발송 응답은 요청이 접수되었다는 뜻입니다. 수신 성공 여부는 핵클이
[웹훅 리포트](https://message-docs.hackle.io/result/api-results/webhook-report)로 전달합니다. 이 패키지의
[웹훅 수신 기능](#발송-결과-웹훅)을 켜거나 직접 만든 경로로 받습니다.

웹훅과 연결할 `messageKey`는 `NotificationSent` 이벤트에서 확인합니다.

```php
use Daworks\HackleMessage\Responses\SendResponse;
use Illuminate\Notifications\Events\NotificationSent;

public function handle(NotificationSent $event): void
{
    if ($event->response instanceof SendResponse) {
        $messageKey = $event->response->messageKey;
    }
}
```

## 발송 결과 웹훅

핵클이 보내는 발송 결과를 받아 라라벨 이벤트로 전달합니다. 기본은 꺼져 있으며, 켜지 않으면 경로를 등록하지
않습니다.

### 웹훅 설정

`.env`에 값을 추가합니다. 비밀값은 추측하기 어려운 긴 임의 문자열로 정합니다. `true`나 `null`처럼 라라벨이 문자열이
아닌 값으로 바꾸는 단어를 넣으면 모든 웹훅을 거부합니다.

```dotenv
HACKLE_MESSAGE_WEBHOOK_ENABLED=true
HACKLE_MESSAGE_WEBHOOK_SECRET=your-random-secret
```

핵클 대시보드의 [API 발송] 메뉴에서 웹훅을 등록합니다.

- **웹훅 URL**: `https://example.com/hackle/webhook`
- **인증 헤더**: `HACKLE_MESSAGE_WEBHOOK_SECRET`과 똑같은 값

핵클에는 웹훅 주소를 워크스페이스마다 1개만 등록할 수 있습니다. 이미 다른 서버에서 결과를 받고 있다면 주소를
바꾸는 순간 그 서버로는 결과가 가지 않습니다. 저장한 값은 최대 1분 뒤부터 적용됩니다.

| 환경 변수 | 기본값 | 설명 |
| --- | --- | --- |
| `HACKLE_MESSAGE_WEBHOOK_ENABLED` | `false` | 웹훅 수신 여부입니다. |
| `HACKLE_MESSAGE_WEBHOOK_SECRET` | | `Authorization` 헤더로 받을 값입니다. 비어 있으면 모든 웹훅을 거부합니다. |
| `HACKLE_MESSAGE_WEBHOOK_PATH` | `hackle/webhook` | 수신 경로입니다. |
| `HACKLE_MESSAGE_WEBHOOK_VERIFY_IP` | `false` | 핵클의 발신 IP에서 온 요청만 받을지 정합니다. |

미들웨어(`webhook.middleware`)와 허용 IP 목록(`webhook.allowed_ips`)은 설정 파일에서 바꿉니다. 0.1.0에서 배포한
설정 파일에는 `webhook` 항목이 없으므로, 바꿀 값만 `'webhook' => ['middleware' => [...]]`처럼 추가합니다. 적지 않은
값은 패키지의 기본값을 사용합니다. 미들웨어에 `web`을 넣으면 CSRF 검사 때문에 웹훅이 거부됩니다.

`php artisan route:cache`를 사용한다면 웹훅을 켜거나 끄고, 경로나 미들웨어를 바꾼 뒤 캐시를 다시 만듭니다.

### 인증

핵클 웹훅에는 서명이 없습니다. 그래서 대시보드에 넣은 인증 헤더 값이 맞는지만 확인하며, 본문이 바뀌지 않았는지는
확인할 수 없습니다. 비밀값이 새어 나가면 누구나 가짜 결과를 보낼 수 있으므로 API 키처럼 관리합니다.

발신 IP 확인은 추가 보호 수단입니다. 허용 목록의 기본값은 핵클 문서에 있는 IP이며, 핵클이 IP를 바꾸면 목록도
바꿔야 합니다. 로드 밸런서나 CDN 같은 프록시 뒤에 있다면 앱의
[신뢰 프록시](https://laravel.com/docs/requests#configuring-trusted-proxies)를 먼저 설정합니다. 설정하지 않으면
프록시의 IP로 판단해 웹훅이 모두 거부됩니다. 모든 프록시를 신뢰하도록 설정하면 IP를 속일 수 있으므로, 앱에 직접
접속할 수 없는 환경에서만 그렇게 설정합니다.

### 결과 처리

`DeliveryReportReceived` 이벤트의 리스너를 만들고
[이벤트에 등록](https://laravel.com/docs/events#registering-events-and-listeners)합니다.

```php
use Daworks\HackleMessage\Events\DeliveryReportReceived;
use Illuminate\Contracts\Queue\ShouldQueue;

class SaveDeliveryReport implements ShouldQueue
{
    public function handle(DeliveryReportReceived $event): void
    {
        $report = $event->report;
        $last = $report->fallback ?? $report->primary;

        // message_key 열에 고유 인덱스가 있어야 합니다.
        MessageResult::upsert([
            'message_key' => $report->messageKey,
            'success' => $report->success,
            'channel' => $last?->messageType,
            'result_code' => $last?->resultCode,
            'result_message' => $last?->resultMessage,
            'delivered_at' => $last?->deliveryAt?->setTimezone(config('app.timezone')),
        ], ['message_key']);
    }
}
```

| `$report`의 값 | 설명 |
| --- | --- |
| `messageKey` | 발송 응답의 `messageKey`와 같은 값입니다. 항상 있습니다. |
| `groupKey` | 발송할 때 `groupKey()`로 지정한 값입니다. |
| `success` | 전체 발송 성공 여부입니다. 대체 발송이 성공해도 `true`입니다. |
| `processedAt` | 메시지 처리 시각입니다. |
| `primary`, `fallback` | 주 채널과 대체 채널의 결과입니다. 대체 발송을 하지 않았으면 `fallback`은 `null`입니다. |

`primary`와 `fallback`에서는 `channelType`, `messageType`, `success`, `resultCode`, `resultMessage`, `carrier`,
`deliveryAt`, `receivedAt`을 읽습니다. 시각은 모두 한국 시간의 `CarbonImmutable`이므로, 저장할 때는 예시처럼 앱의
시간대로 바꿉니다. 결과 코드의 뜻은
[핵클 응답 코드](https://message-docs.hackle.io/api/start/response-code#webhook-result-code)에서 확인합니다.

핵클은 값이 없는 필드를 보내지 않으므로 `messageKey`를 뺀 모든 값은 `null`일 수 있습니다. 형식이 문서와 다른 값도
`null`이 됩니다. `success`가 `null`이면 성공도 실패도 아니므로 `=== true`나 `=== false`로 비교합니다. `receivedAt`이
`null`이면 발송은 되었지만 수신 확인을 받지 못한 상태입니다.

채널과 메시지 유형은 문자열이므로 RCS처럼 이 패키지가 발송하지 않는 유형도 받을 수 있습니다. 이 표에 없는 필드는
`$report->get('primary.isChannelFriend')`처럼 읽습니다.

### 응답과 재전송

핵클은 5초 안에 200, 201, 202 응답을 받지 못하면 최대 5회 다시 보냅니다.

| 상황 | 응답 | 결과 |
| --- | --- | --- |
| 이벤트 전달 완료 | 200 | 다시 보내지 않습니다. |
| 리스너에서 예외 발생 | 500 | 다시 보냅니다. 앞서 실행된 리스너도 다시 실행됩니다. |
| 본문이 깨졌거나 `messageKey`가 없음 | 400 | 다시 보냅니다. 본문을 뺀 `InvalidWebhookException`을 기록합니다. |
| 인증 헤더가 다름 | 401 | 다시 보냅니다. 이벤트가 발생하지 않습니다. |
| 비밀값이 비어 있거나 허용하지 않은 IP | 403 | 다시 보냅니다. 이벤트가 발생하지 않습니다. |

재전송이 모두 실패하면 그 결과는 다시 받을 수 없으며, 핵클 대시보드에서 확인합니다.

저장이나 외부 요청처럼 시간이 걸리는 작업은 `ShouldQueue` 리스너에서 처리합니다. 큐에 넣은 뒤에는 200을 응답하므로
리스너가 실패해도 핵클이 다시 보내지 않습니다. 이때는 큐의 재시도와 실패한 작업 기록으로 처리합니다.

### 중복 처리

같은 결과가 여러 번 올 수 있습니다. 이 패키지는 중복을 걸러 내지 않습니다. 중복이라고 판단해 버리면 처리에 실패한
결과까지 사라질 수 있기 때문입니다.

- **패키지가 보장하는 것**: 인증을 통과하고 읽을 수 있는 웹훅은 받을 때마다 이벤트를 발생시키고, 동기 리스너가 모두
  끝나거나 큐에 들어간 뒤에만 200을 응답합니다.
- **앱이 해야 할 것**: 같은 `messageKey`를 여러 번 처리해도 결과가 같게 만듭니다. `messageKey` 열에 고유 인덱스를
  두고 위 예시처럼 `upsert()`로 저장합니다. `updateOrCreate()`는 라라벨 버전에 따라 같은 결과가 동시에 오면 고유
  인덱스 오류가 날 수 있습니다. 고객 안내나 재발송처럼 한 번만 해야 하는 작업은 이미 처리했는지 앱에서 기록하고
  확인합니다.

발송 응답을 저장하기 전에 웹훅이 먼저 도착할 수도 있으므로, 저장된 `messageKey`가 없어도 결과를 버리지 않습니다.
`messageKey`를 받지 못한 발송(`wasAlreadyAccepted()`)까지 찾으려면 발송할 때 고유한 `groupKey()`를 지정합니다.

## 중복 발송 방지와 재시도

모든 발송 요청에 멱등키를 넣습니다. 핵클은 10분 안에 같은 키로 받은 요청을 다시 처리하지 않습니다.
알림으로 보내면 알림 아이디로 키를 만들므로, 큐가 같은 작업을 다시 실행해도 키가 바뀌지 않습니다.

| 상황 | 발송 · 예약 | 조회 | 업로드 |
| --- | --- | --- | --- |
| 응답을 받지 못함 | 같은 멱등키로 재시도 | 재시도 | 재시도하지 않음 |
| 요청 한도 초과(429) | `Retry-After`만큼 기다린 뒤 재시도 | 같음 | 같음 |
| 핵클 서버 오류(`A900`) | 재시도하지 않음 | 재시도 | 재시도하지 않음 |
| 그 밖의 오류 | 재시도하지 않음 | 재시도하지 않음 | 재시도하지 않음 |

응답을 받지 못해 재시도했을 때 핵클이 중복 요청(`A301`)이라고 답하면, 첫 요청이 접수된 것으로 처리합니다.
이때 `messageKey`는 `null`이고 `wasAlreadyAccepted()`는 `true`입니다. 재시도가 다른 오류로 끝나면 그 예외를 던지되,
첫 요청이 접수되었을 수 있으므로 `mayHaveBeenAccepted()`는 `true`입니다.

큐가 작업을 다시 실행했을 때 첫 요청이 이미 접수되어 있으면 `DuplicateRequestException`이 발생합니다. 이 경우
메시지가 이미 발송되었을 수 있어도 작업은 실패로 기록됩니다.

> 멱등키는 10분이 지나면 효력이 없습니다. 실패한 큐 작업을 나중에 다시 실행하기 전에는 핵클 대시보드에서
> 발송 여부를 먼저 확인합니다.

## 오류 처리

모든 예외는 `Daworks\HackleMessage\Exceptions\HackleException`을 상속합니다.

```php
use Daworks\HackleMessage\Exceptions\HackleException;

try {
    Hackle::sms()->send($message);
} catch (HackleException $e) {
    $e->getErrorCode();         // 핵클 오류 코드. 예: 'A304'
    $e->getStatusCode();        // HTTP 상태 코드
    $e->mayHaveBeenAccepted();  // true이면 이미 접수되었을 수 있으므로 바로 다시 보내지 않습니다.
}
```

| 예외 | 상황 |
| --- | --- |
| `ConfigurationException` | API 키가 없거나 API 주소가 HTTPS가 아닙니다. |
| `InvalidMessageException` | 메시지에 필요한 값이 없거나 형식이 틀립니다. |
| `ApiException` | 핵클이 오류를 응답했습니다. |
| `RateLimitException` | 요청 한도를 넘었습니다. `getRetryAfter()`로 대기 시간을 확인합니다. |
| `DuplicateRequestException` | 10분 안에 같은 멱등키로 이미 요청했습니다. |
| `NoResponseException` | 연결 오류나 타임아웃으로 응답을 받지 못했습니다. |
| `UnexpectedResponseException` | 성공 상태 코드를 받았지만 응답 형식이 문서와 다릅니다. |
| `InvalidWebhookException` | 받은 웹훅의 본문이 깨졌거나 `messageKey`가 없습니다. |

오류 코드의 뜻은 [핵클 응답 코드](https://message-docs.hackle.io/api/start/response-code)에서 확인합니다.
예외 메시지와 이 패키지의 스택 트레이스 인자에는 API 키와 전화번호가 들어가지 않습니다. 앱과 라라벨의 스택
트레이스 인자는 가리지 않습니다.

## laravel-sens에서 이전

[daworks/laravel-sens](https://github.com/Daworks/laravel-sens)와 채널 사용법이 같습니다. `use` 문의
네임스페이스를 `Daworks\Sens`에서 `Daworks\HackleMessage`로 바꾸고 다음 차이를 반영합니다.

| laravel-sens | 이 패키지 |
| --- | --- |
| `to()`를 여러 번 호출해 여러 명에게 발송 | 메시지마다 한 명만 지정합니다. 다른 번호로 다시 호출하면 예외가 발생합니다. |
| LMS 제목 선택 | `subject()`가 필수입니다. |
| `plusFriendId('@채널')` | `profileKey('발신 프로필 키')`를 사용합니다. 두 값은 서로 다릅니다. |
| `countryCode()`, `setSchedule()` | 제공하지 않습니다. |
| `fileId()`, `uploadAttachment($name, $base64)` | `fileKey()`, `uploadFile($name, $contents)`를 사용합니다. 파일 내용을 base64로 변환하지 않습니다. |
| 버튼의 `type` 등 필드 | 핵클 API 문서의 형식을 따릅니다. |
| `Sens::sms()->send($message->toArray())` | `Hackle::sms()->send($message)`로 메시지 객체를 전달합니다. |
| `$response->requestId` | `$response->messageKey`를 사용합니다. |
| `findByRequestId()`, `findMessages()`, `findMessage()` | 핵클에 결과 조회 API가 없습니다. 웹훅으로 확인합니다. |
| `getReservationStatus()`, `cancelReservation()` | 핵클에 예약 조회 · 취소 API가 없습니다. |
| `SensException` | `HackleException`을 사용합니다. |

## 테스트

```bash
composer install
vendor/bin/phpunit
```

테스트는 가짜 HTTP 응답을 사용하므로 실제 메시지를 보내지 않습니다.

## 라이선스

[Apache License 2.0](LICENSE.md)으로 배포합니다. laravel-sens에서 가져온 부분의 저작권 표시는
[NOTICE](NOTICE)에 있습니다.
