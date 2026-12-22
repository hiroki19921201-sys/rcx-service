<?php
// ===================================================
// RCX SALES お問い合わせフォーム メール送信スクリプト
// ===================================================

// --- 設定 ---
$to_email   = 'info@rcx-service.com';
$subject    = '【RCX SALES】お問い合わせがありました';
$thank_you  = 'https://rcx-service.com/thanks.html';

// --- Google スプレッドシート連携URL ---
$gas_url = 'https://script.google.com/macros/s/AKfycbzzfuYqOtnokSZxrrpDb2dsl7wuwf0U3rMx0zVyWxlkSHP3AkFW4eBlhyAlZcNeaj4/exec';

// --- エンコーディング設定 ---
mb_language('uni');
mb_internal_encoding('UTF-8');

// --- スプレッドシートへデータ送信 ---
function postToSpreadsheet($url, $data) {
    if ($url === 'YOUR_GAS_URL_HERE' || $url === '') return;
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_exec($ch);
    curl_close($ch);
}

// --- POST以外はトップにリダイレクト ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: https://rcx-service.com/');
    exit;
}

// --- ハニーポット（スパム対策）---
if (!empty($_POST['_honey'])) {
    header('Location: ' . $thank_you);
    exit;
}

// --- 入力値取得・サニタイズ ---
$company = isset($_POST['company']) ? trim(strip_tags($_POST['company'])) : '';
$name    = isset($_POST['name'])    ? trim(strip_tags($_POST['name']))    : '';
$email   = isset($_POST['email'])   ? trim(strip_tags($_POST['email']))   : '';
$phone   = isset($_POST['phone'])   ? trim(strip_tags($_POST['phone']))   : '';
$message = isset($_POST['message']) ? trim(strip_tags($_POST['message'])) : '';
$category = isset($_POST['category']) ? trim(strip_tags($_POST['category'])) : '';
$allowed_categories = ['サンプル請求', 'お見積もり', 'デモ・製品説明のご依頼', '導入のご相談', 'その他'];
if (!in_array($category, $allowed_categories, true)) { $category = ''; }

// --- スパム判定 ---
// 種別が無い送信はフォーム画面を通らない直接送信なので、記録せず完了ページへ
if ($category === '') {
    header('Location: ' . $thank_you);
    exit;
}
// 本文に日本語（ひらがな・カタカナ・漢字）が無い送信は要確認扱い
$is_suspect = !preg_match('/[\x{3040}-\x{30FF}\x{4E00}-\x{9FFF}\x{FF66}-\x{FF9F}]/u', $message);

// --- バリデーション ---
$errors = [];
if ($name === '') {
    $errors[] = 'お名前は必須です。';
}
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = '有効なメールアドレスを入力してください。';
}
if ($message === '') {
    $errors[] = 'お問い合わせ内容は必須です。';
}

// エラーがあればトップに戻す
if (!empty($errors)) {
    header('Location: https://rcx-service.com/#contact');
    exit;
}

// --- 管理者宛メール本文 ---
if ($category !== '') { $subject .= '（' . $category . '）'; }
$date_str = date('Y/m/d H:i');
$body  = "RCX SALES ウェブサイトから、お問い合わせがありました。" . "\r\n\r\n";
$body .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━" . "\r\n";
$body .= "■ お問い合わせ種別: " . $category . "\r\n";
$body .= "■ 会社名: " . $company . "\r\n";
$body .= "■ お名前: " . $name . "\r\n";
$body .= "■ メールアドレス: " . $email . "\r\n";
$body .= "■ 電話番号: " . $phone . "\r\n";
$body .= "■ お問い合わせ内容:" . "\r\n" . $message . "\r\n";
$body .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━" . "\r\n\r\n";
$body .= "送信日時: " . $date_str . "\r\n";
$body .= "送信元IP: " . $_SERVER['REMOTE_ADDR'] . "\r\n";

// --- 管理者宛メールヘッダー ---
$headers  = "From: RCX SALES <info@rcx-service.com>" . "\r\n";
$headers .= "Reply-To: " . $name . " <" . $email . ">" . "\r\n";

// --- 管理者宛メール送信 ---
// 日本語を含まない送信は通知メール・自動返信を送らない（スプレッドシートには記録）
$result = $is_suspect ? false : mb_send_mail($to_email, $subject, $body, $headers);

// --- スプレッドシートに記録 ---
postToSpreadsheet($gas_url, [
    'type'    => 'contact',
    'date'    => $date_str,
    'company' => $company,
    'name'    => $name,
    'email'   => $email,
    'phone'   => $phone,
    'message' => ($is_suspect ? '【要確認:日本語なし】' : '') . ($category !== '' ? '【' . $category . '】' . "\n" : '') . $message,
    'category' => $category,
    'ip'      => $_SERVER['REMOTE_ADDR']
]);

// --- 自動返信メール（お客様宛） ---
if ($result) {
    $auto_subject = '【RCX SALES】お問い合わせありがとうございます';

    $auto_body  = $name . " 様" . "\r\n\r\n";
    $auto_body .= "この度はRCX SALESへお問い合わせいただき、" . "\r\n";
    $auto_body .= "誠にありがとうございます。" . "\r\n\r\n";
    $auto_body .= "お問い合わせ内容を確認のうえ、" . "\r\n";
    $auto_body .= "担当者より折り返しご連絡させていただきます。" . "\r\n";
    $auto_body .= "恐れ入りますが、しばらくお待ちくださいませ。" . "\r\n\r\n";
    $auto_body .= "─────────────────────────" . "\r\n";
    $auto_body .= "▼ お問い合わせ内容" . "\r\n";
    $auto_body .= "─────────────────────────" . "\r\n";
    $auto_body .= "お問い合わせ種別: " . $category . "\r\n";
    $auto_body .= "会社名: " . $company . "\r\n";
    $auto_body .= "お名前: " . $name . "\r\n";
    $auto_body .= "メールアドレス: " . $email . "\r\n";
    $auto_body .= "電話番号: " . $phone . "\r\n";
    $auto_body .= "お問い合わせ内容:" . "\r\n" . $message . "\r\n";
    $auto_body .= "─────────────────────────" . "\r\n\r\n";
    $auto_body .= "※ このメールは自動送信されています。" . "\r\n";
    $auto_body .= "  このメールへの直接のご返信にはお答えできかねますので、" . "\r\n";
    $auto_body .= "  ご了承ください。" . "\r\n\r\n";
    $auto_body .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━" . "\r\n";
    $auto_body .= "RCX SALES（RCXセールス株式会社）" . "\r\n";
    $auto_body .= "https://rcx-service.com/" . "\r\n";
    $auto_body .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━" . "\r\n";

    $auto_headers = "From: RCX SALES <info@rcx-service.com>" . "\r\n";

    mb_send_mail($email, $auto_subject, $auto_body, $auto_headers);
}

// --- 完了ページへリダイレクト ---
header('Location: ' . $thank_you);
exit;
