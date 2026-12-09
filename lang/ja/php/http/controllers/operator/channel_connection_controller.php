<?php

// I18N-01 — ja translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'このワークスペースは現在読み取り専用のため、何も変更されていません。',
    'not_set_up' => 'チャネル接続はまだ有効になっていないため、何も送信されていません。',
    'not_connected' => 'この施設はまだChannexに接続されていません。',
    'channex_refused' => 'Channexがリクエストを拒否しました。ここでは何も変更されていません。しばらくしてからもう一度お試しください。',
    'channex_unreachable' => 'Channexに接続できませんでした。ここでは何も変更されていません。しばらくしてからもう一度お試しください。',
    'connect_started' => ':propertyをChannexに接続しています。1〜2分かかります。完了するとページに表示されます。',
    'sync_started' => 'Channexに全データを送信しています：今後500日分の空室状況、料金、販売制限。',
    'sync_once_a_day' => '過去24時間以内に全データを送信済みです。Channexでは全データの送信は1日1回までです。変更は引き続き自動で送信されます。',
    'refreshed' => 'Channexからチャネル一覧を再読み込みしました。',
    'unknown_ota' => 'そのチャネルはこの施設の一覧にありません。一覧を再読み込みしてから、もう一度お試しください。',
    'ota_on' => 'チャネルをオンにしました。空室状況と料金を受け取り、予約がここに届くようになります。',
    'ota_off' => 'チャネルをオフにしました。空室状況と料金は送信されなくなります。',
    'disconnected' => '接続を解除しました。この施設の情報はChannexに送信されなくなります。Channexから引き続き届く予約は受け付けます。',
    'retry_started' => 'その予約の取り込みを再試行しています。',
    'nothing_to_retry' => '再試行するものはありません。予約はすでに取り込まれているか、自動で再試行中です。',
];
