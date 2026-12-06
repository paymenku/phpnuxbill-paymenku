<?php

/**
 * PHP Mikrotik Billing (https://github.com/hotspotbilling/phpnuxbill/)
 *
 * Payment Gateway Paymenku (https://paymenku.com)
 * API docs: https://docs.paymenku.com
 *
 * Status in tbl_payment_gateway: 1 unpaid, 2 paid, 3 failed/expired, 4 cancelled.
 **/

function paymenku_validate_config()
{
    global $config;
    if (empty($config['paymenku_api_key']) || empty($config['paymenku_webhook_secret'])) {
        Message::sendTelegram("Paymenku payment gateway not configured");
        r2(getUrl('order/package'), 'w', Lang::T("Admin has not yet setup Paymenku payment gateway, please tell admin"));
    }
}

function paymenku_show_config()
{
    global $ui, $config;
    $channels = [];
    $error = '';
    if (!empty($config['paymenku_api_key'])) {
        $res = paymenku_request('GET', 'payment-channels');
        if ($res['ok']) {
            $channels = $res['data'];
        } else {
            $error = $res['message'];
        }
    }
    $ui->assign('_title', 'Paymenku - Payment Gateway');
    $ui->assign('channels', $channels);
    $ui->assign('channel_error', $error);
    $ui->assign('enabled_channels', paymenku_enabled_channels());
    $ui->assign('key_mode', paymenku_key_mode());
    $ui->assign('callback_url', getUrl('callback/paymenku'));
    $ui->assign('csrf_token', Csrf::generateAndStoreToken());
    $ui->display('paymenku.tpl');
}

function paymenku_save_config()
{
    global $admin;
    if (!Csrf::check(_post('csrf_token'))) {
        r2(getUrl('paymentgateway/paymenku'), 'e', Lang::T('Invalid or Expired CSRF Token') . '.');
    }
    // Secrets are never echoed back to the form, so an empty field keeps the stored value.
    $api_key = _post('paymenku_api_key');
    if ($api_key !== '') {
        if (!preg_match('/^sk_(live|test)_[A-Za-z0-9]+$/', $api_key)) {
            r2(getUrl('paymentgateway/paymenku'), 'e', Lang::T('API Key must start with sk_live_ or sk_test_'));
        }
        paymenku_set_config('paymenku_api_key', $api_key);
    }
    $secret = _post('paymenku_webhook_secret');
    if ($secret !== '') {
        paymenku_set_config('paymenku_webhook_secret', $secret);
    }
    $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', _post('paymenku_reference_prefix')));
    paymenku_set_config('paymenku_reference_prefix', substr($prefix ?: 'NUX', 0, 10));
    paymenku_set_config('paymenku_sandbox_activation', _post('paymenku_sandbox_activation') === 'yes' ? 'yes' : 'no');

    $channels = [];
    if (isset($_POST['paymenku_channel']) && is_array($_POST['paymenku_channel'])) {
        foreach ($_POST['paymenku_channel'] as $code) {
            $code = preg_replace('/[^a-z0-9_]/', '', strtolower($code));
            if ($code !== '') {
                $channels[] = $code;
            }
        }
    }
    paymenku_set_config('paymenku_channel', implode(',', array_unique($channels)));

    _log('[' . $admin['username'] . ']: Paymenku ' . Lang::T('Settings_Saved_Successfully') . ' ' . json_encode($channels), 'Admin', $admin['id']);
    r2(getUrl('paymentgateway/paymenku'), 's', Lang::T('Settings_Saved_Successfully'));
}

function paymenku_create_transaction($trx, $user)
{
    global $config, $routes, $ui;
    $enabled = paymenku_enabled_channels();
    $channel = isset($routes[4]) ? preg_replace('/[^a-z0-9_]/', '', strtolower($routes[4])) : '';
    $amount = (int) round((float) $trx['price']);

    if ($channel === '' || !in_array($channel, $enabled, true)) {
        $res = paymenku_request('GET', 'payment-channels');
        if (!$res['ok']) {
            Message::sendTelegram("Paymenku payment-channels failed\n\n" . $res['message']);
            r2(getUrl('order/package'), 'e', Lang::T("Failed to load payment channels, please try again later."));
        }
        $fees = [];
        $fee = paymenku_request('GET', 'merchant/fee-calculator?' . http_build_query(['amount' => $amount]));
        if ($fee['ok'] && is_array($fee['data'])) {
            foreach ($fee['data'] as $f) {
                if (isset($f['code'], $f['total_fee']['customer'])) {
                    $fees[$f['code']] = (float) $f['total_fee']['customer'];
                }
            }
        }
        $list = [];
        foreach ($res['data'] as $ch) {
            if (!in_array($ch['code'], $enabled, true)) {
                continue;
            }
            $ch['customer_fee'] = isset($fees[$ch['code']]) ? $fees[$ch['code']] : null;
            $ch['available'] = $amount >= (int) $ch['min_amount'] && $amount <= (int) $ch['max_amount'];
            $list[] = $ch;
        }
        $ui->assign('_title', 'Paymenku ' . Lang::T('Payment Channel'));
        $ui->assign('channels', $list);
        $ui->assign('amount', $amount);
        $ui->assign('path', $routes[2] . '/' . $routes[3]);
        $ui->display('paymenku_channel.tpl');
        die();
    }

    $reference = paymenku_reference($trx['id'], $channel);
    $email = (strpos((string) $user['email'], '@') !== false) ? $user['email']
        : preg_replace('/[^a-z0-9._-]/', '', strtolower($user['username'])) . '@' . preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']);
    $body = [
        'channel_code' => $channel,
        'amount' => $amount,
        'reference_id' => $reference,
        'customer_name' => $user['fullname'] ?: $user['username'],
        'customer_email' => $email,
        'return_url' => getUrl('order/view/' . $trx['id'] . '/check'),
        'order_items' => [
            ['name' => substr((string) $trx['plan_name'], 0, 100), 'quantity' => 1],
        ],
    ];
    if (!empty($user['phonenumber'])) {
        $body['customer_phone'] = $user['phonenumber'];
    }

    $res = paymenku_request('POST', 'transaction/create', $body, $reference);
    if (!$res['ok'] || empty($res['data']['trx_id']) || empty($res['data']['pay_url'])) {
        Message::sendTelegram("Paymenku create transaction failed\n\n" . $res['message'] . "\n\n" . json_encode($body, JSON_PRETTY_PRINT));
        r2(getUrl('order/package'), 'e', Lang::T("Failed to create transaction.") . ' ' . $res['message']);
    }
    $data = $res['data'];

    $d = ORM::for_table('tbl_payment_gateway')->find_one($trx['id']);
    $d->gateway_trx_id = $data['trx_id'];
    $d->pg_url_payment = $data['pay_url'];
    $d->payment_method = $channel;
    $d->pg_request = json_encode($data);
    if (!empty($data['payment_info']['expiration_date'])) {
        $d->expired_date = date('Y-m-d H:i:s', strtotime($data['payment_info']['expiration_date']));
    }
    $d->save();

    header('Location: ' . $data['pay_url']);
    exit();
}

function paymenku_get_status($trx, $user)
{
    if ($trx['status'] == 2) {
        r2(getUrl('order/view/' . $trx['id']), 's', Lang::T("Transaction has been paid."));
    }
    if (empty($trx['gateway_trx_id'])) {
        r2(getUrl('order/view/' . $trx['id']), 'w', Lang::T("Transaction still unpaid."));
    }
    $res = paymenku_request('GET', 'check-status/' . rawurlencode($trx['gateway_trx_id']));
    if (!$res['ok']) {
        Message::sendTelegram("Paymenku check status failed\n\n" . $res['message']);
        r2(getUrl('order/view/' . $trx['id']), 'w', Lang::T("Payment check failed."));
    }
    $result = paymenku_apply_status($trx['id'], $res['data']);
    $type = ($result === 'paid' || $result === 'already_paid') ? 's' : (($result === 'pending') ? 'w' : 'd');
    r2(getUrl('order/view/' . $trx['id']), $type, paymenku_result_message($result));
}

function paymenku_payment_notification()
{
    global $config;
    header('Content-Type: application/json');
    $raw = file_get_contents('php://input');
    $timestamp = isset($_SERVER['HTTP_X_PAYMENKU_TIMESTAMP']) ? $_SERVER['HTTP_X_PAYMENKU_TIMESTAMP'] : '';
    $signature = isset($_SERVER['HTTP_X_PAYMENKU_SIGNATURE']) ? $_SERVER['HTTP_X_PAYMENKU_SIGNATURE'] : '';
    $secret = isset($config['paymenku_webhook_secret']) ? $config['paymenku_webhook_secret'] : '';

    // Fail closed: a missing secret or header must never skip verification.
    if ($secret === '' || $raw === '' || $timestamp === '' || $signature === '') {
        paymenku_reply(401, 'unauthorized');
    }
    if (!ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
        paymenku_reply(401, 'stale timestamp');
    }
    if (!hash_equals(hash_hmac('sha256', $timestamp . '.' . $raw, $secret), $signature)) {
        paymenku_reply(401, 'invalid signature');
    }

    $json = json_decode($raw, true);
    if (!is_array($json) || empty($json['trx_id']) || empty($json['reference_id'])) {
        paymenku_reply(400, 'invalid payload');
    }
    $trx = ORM::for_table('tbl_payment_gateway')
        ->where('gateway', 'paymenku')
        ->where('gateway_trx_id', $json['trx_id'])
        ->find_one();
    if (!$trx) {
        // Acknowledge so Paymenku stops retrying a transaction this install does not own.
        paymenku_reply(200, 'transaction not found');
    }

    // Paid is confirmed against the API before any package is activated.
    $data = $json;
    if ($json['status'] === 'paid' && $trx['status'] != 2) {
        $res = paymenku_request('GET', 'check-status/' . rawurlencode($json['trx_id']));
        if (!$res['ok']) {
            paymenku_reply(503, 'status check failed, retry later');
        }
        $data = $res['data'];
    }
    $result = paymenku_apply_status($trx['id'], $data);
    paymenku_reply($result === 'activation_failed' ? 500 : 200, $result);
}

/**
 * Applies a Paymenku status to one tbl_payment_gateway row under a MySQL named
 * lock, so a webhook and a customer "check" click cannot activate twice.
 */
function paymenku_apply_status($id, $data)
{
    global $config, $trx;
    $db = ORM::get_db();
    $lock = 'paymenku_trx_' . (int) $id;
    $stmt = $db->prepare('SELECT GET_LOCK(?, 10)');
    $stmt->execute([$lock]);
    if ((int) $stmt->fetchColumn() !== 1) {
        return 'busy';
    }
    try {
        $trx = ORM::for_table('tbl_payment_gateway')->find_one($id);
        if (!$trx) {
            return 'not_found';
        }
        if ($trx['status'] == 2) {
            return 'already_paid';
        }
        if (isset($data['trx_id']) && $data['trx_id'] !== $trx['gateway_trx_id']) {
            return 'mismatch';
        }
        $status = isset($data['status']) ? strtolower($data['status']) : '';
        $channel = paymenku_channel_code($data);

        if ($status === 'paid') {
            $isSandbox = !empty($data['is_sandbox']);
            if ($isSandbox !== (paymenku_key_mode() === 'test')) {
                Message::sendTelegram("Paymenku: sandbox flag does not match API key mode, payment ignored\n\n" . json_encode($data, JSON_PRETTY_PRINT));
                return 'mode_mismatch';
            }
            if ($isSandbox && $config['paymenku_sandbox_activation'] !== 'yes') {
                return 'sandbox_blocked';
            }
            // Customer pays the base price plus any customer-side fee, never less.
            if (isset($data['amount']) && (float) $data['amount'] + 0.5 < (float) $trx['price']) {
                Message::sendTelegram("Paymenku: paid amount lower than order price\n\n" . json_encode($data, JSON_PRETTY_PRINT));
                return 'amount_mismatch';
            }
            $user = ORM::for_table('tbl_customers')->find_one($trx['user_id']);
            if (!$user) {
                $user = ORM::for_table('tbl_customers')->where('username', $trx['username'])->find_one();
            }
            if (!$user || !Package::rechargeUser($user['id'], $trx['routers'], $trx['plan_id'], $trx['gateway'], 'Paymenku ' . $channel)) {
                Message::sendTelegram("Paymenku: package activation FAILED\n\n" . json_encode($data, JSON_PRETTY_PRINT));
                return 'activation_failed';
            }
            $trx->pg_paid_response = json_encode($data);
            $trx->payment_method = 'Paymenku';
            $trx->payment_channel = substr($channel, 0, 32);
            $trx->paid_date = !empty($data['paid_at']) ? date('Y-m-d H:i:s', strtotime($data['paid_at'])) : date('Y-m-d H:i:s');
            $trx->status = 2;
            $trx->save();
            return 'paid';
        }
        if (in_array($status, ['expired', 'failed', 'cancelled'], true)) {
            if ($trx['status'] == 1) {
                $trx->pg_paid_response = json_encode($data);
                $trx->status = ($status === 'cancelled') ? 4 : 3;
                $trx->save();
            }
            return $status;
        }
        if ($status === 'refunded') {
            Message::sendTelegram("Paymenku: transaction refunded, review the customer package manually\n\n" . json_encode($data, JSON_PRETTY_PRINT));
            return 'refunded';
        }
        return 'pending';
    } finally {
        $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
    }
}

function paymenku_result_message($result)
{
    switch ($result) {
        case 'paid':
            return Lang::T("Transaction has been paid.");
        case 'already_paid':
            return Lang::T("Transaction has been paid..");
        case 'pending':
            return Lang::T("Transaction still unpaid.");
        case 'expired':
        case 'failed':
            return Lang::T("Transaction expired.");
        case 'cancelled':
            return Lang::T("Transaction cancelled.");
        case 'sandbox_blocked':
            return Lang::T("Sandbox payment received. Package activation for sandbox is disabled.");
        case 'activation_failed':
            return Lang::T("Failed to activate your Package, try again later.");
        default:
            return Lang::T("Payment check failed.");
    }
}

function paymenku_request($method, $path, $body = null, $idempotencyKey = null)
{
    global $config, $http_proxy, $http_proxyauth;
    $headers = [
        'Authorization: Bearer ' . $config['paymenku_api_key'],
        'Accept: application/json',
    ];
    $ch = curl_init(paymenku_get_server() . $path);
    if ($method === 'POST') {
        $headers[] = 'Content-Type: application/json';
        if ($idempotencyKey !== null) {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    if (!empty($http_proxy)) {
        curl_setopt($ch, CURLOPT_PROXY, $http_proxy);
        if (!empty($http_proxyauth)) {
            curl_setopt($ch, CURLOPT_PROXYUSERPWD, $http_proxyauth);
        }
    }
    $out = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($out === false) {
        return ['ok' => false, 'code' => 0, 'message' => 'Network error: ' . $err, 'data' => null];
    }
    $json = json_decode($out, true);
    // The API uses two envelopes: {status: "success"} and {success: true}.
    $ok = $code >= 200 && $code < 300 && is_array($json)
        && ((isset($json['status']) && $json['status'] === 'success') || (isset($json['success']) && $json['success'] === true));
    $message = is_array($json) && isset($json['message']) ? $json['message'] : substr((string) $out, 0, 200);
    if (is_array($json) && !empty($json['errors'])) {
        $message .= ' ' . json_encode($json['errors']);
    }
    return [
        'ok' => $ok,
        'code' => $code,
        'message' => 'HTTP ' . $code . ': ' . $message,
        'data' => ($ok && isset($json['data'])) ? $json['data'] : null,
    ];
}

function paymenku_get_server()
{
    global $paymenku_base_url;
    // Optional override in config.php, e.g. for a local mock during development.
    if (!empty($paymenku_base_url)) {
        return rtrim($paymenku_base_url, '/') . '/';
    }
    return 'https://paymenku.com/api/v1/';
}

function paymenku_reference($id, $channel)
{
    global $config;
    $prefix = !empty($config['paymenku_reference_prefix']) ? $config['paymenku_reference_prefix'] : 'NUX';
    return $prefix . '-' . $id . '-' . $channel;
}

function paymenku_enabled_channels()
{
    global $config;
    if (empty($config['paymenku_channel'])) {
        return [];
    }
    return array_values(array_filter(explode(',', $config['paymenku_channel'])));
}

function paymenku_key_mode()
{
    global $config;
    $key = isset($config['paymenku_api_key']) ? $config['paymenku_api_key'] : '';
    if (strpos($key, 'sk_live_') === 0) {
        return 'live';
    }
    if (strpos($key, 'sk_test_') === 0) {
        return 'test';
    }
    return '';
}

/** payment_channel is a string in the webhook and an object in check-status. */
function paymenku_channel_code($data)
{
    if (!isset($data['payment_channel'])) {
        return '';
    }
    $pc = $data['payment_channel'];
    if (is_array($pc)) {
        return isset($pc['code']) ? (string) $pc['code'] : '';
    }
    return (string) $pc;
}

function paymenku_set_config($setting, $value)
{
    $d = ORM::for_table('tbl_appconfig')->where('setting', $setting)->find_one();
    if (!$d) {
        $d = ORM::for_table('tbl_appconfig')->create();
        $d->setting = $setting;
    }
    $d->value = $value;
    $d->save();
}

function paymenku_reply($code, $message)
{
    http_response_code($code);
    die(json_encode(['status' => $code < 300 ? 'ok' : 'error', 'message' => $message]));
}
