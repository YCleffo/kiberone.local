<?php

declare(strict_types=1);

// Local HTTP load test. Only schema is copied; accounts, messages and settings are synthetic.
require_once dirname(__DIR__, 2) . '/common/config/env.php';
kiberone_env_bootstrap();

$options = getopt('', ['users:', 'workers:', 'rounds:', 'mixed:', 'help']);
if (isset($options['help'])) {
    echo "php KiberOneYii2/backend/tests/load.php --users=400 --mixed=300 --workers=8 --rounds=1\n";
    exit(0);
}
$users = max(2, min(1000, (int)($options['users'] ?? 400)));
$mixed = max(1, min($users, (int)($options['mixed'] ?? 300)));
$workers = max(1, min(16, (int)($options['workers'] ?? 8)));
$rounds = max(1, min(20, (int)($options['rounds'] ?? 1)));
$root = dirname(__DIR__, 2);
$config = (require $root . '/common/config/main-local.php')['components']['db'];
require_once __DIR__ . '/IsolatedDatabase.php';
$database = new \backend\tests\IsolatedDatabase($config);
$testName = $database->name;
$processes = [];
$logFiles = [];
$ports = [];
$tokens = [];
$expected = [];
$failures = [];
$chatId = 0;
$test = null;

function assertLoad(bool $pass, string $message): void
{
    if (!$pass) throw new RuntimeException($message);
}

function requestSpec(int $user, string $path, ?array $payload = null, ?string $requestKey = null): array
{
    return ['user' => $user, 'path' => $path, 'payload' => $payload, 'request_key' => $requestKey];
}

/** Start all requests before collecting results. Each HTTP worker connects to the same test schema. */
function wave(string $stage, array $requests): array
{
    global $tokens, $ports, $failures, $users;
    $multi = curl_multi_init();
    curl_multi_setopt($multi, CURLMOPT_MAX_TOTAL_CONNECTIONS, $users);
    $handles = [];
    foreach ($requests as $index => $spec) {
        $port = $ports[$index % count($ports)];
        $curl = curl_init('http://127.0.0.1:' . $port . '/api/v1/' . $spec['path']);
        $headers = ['Authorization: Bearer ' . $tokens[$spec['user']], 'Accept: application/json', 'Content-Type: application/json'];
        if ($spec['request_key'] !== null) $headers[] = 'Idempotency-Key: ' . $spec['request_key'];
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 60,
            CURLOPT_TIMEOUT => 180,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($spec['payload'] !== null) {
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($spec['payload'], JSON_THROW_ON_ERROR));
        }
        curl_multi_add_handle($multi, $curl);
        $handles[$index] = $curl;
    }
    do {
        $status = curl_multi_exec($multi, $running);
        if ($running && curl_multi_select($multi, 1) === -1) usleep(1000);
    } while ($running && $status === CURLM_OK);
    $transportErrors = [];
    while ($info = curl_multi_info_read($multi)) {
        if ($info['result'] !== CURLE_OK) {
            $transportErrors[spl_object_id($info['handle'])] = curl_strerror($info['result']);
        }
    }
    $results = [];
    $times = [];
    $errors = 0;
    foreach ($handles as $index => $curl) {
        $code = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $times[] = (float)curl_getinfo($curl, CURLINFO_TOTAL_TIME) * 1000;
        $response = json_decode((string)curl_multi_getcontent($curl), true);
        $ok = $code >= 200 && $code < 300 && is_array($response) && ($response['success'] ?? false) === true;
        if (!$ok) {
            $errors++;
            if (count($failures) < 20) {
                $failures[] = $stage . ' ' . $requests[$index]['path'] . ' HTTP ' . $code
                    . ' ' . ($response['error']['code'] ?? $transportErrors[spl_object_id($curl)] ?? curl_error($curl));
            }
        }
        $results[$index] = $ok ? ($response['data'] ?? []) : null;
        curl_multi_remove_handle($multi, $curl);
        curl_close($curl);
    }
    curl_multi_close($multi);
    sort($times);
    $count = count($times);
    $p95 = $times[max(0, (int)ceil($count * .95) - 1)] ?? 0;
    $p99 = $times[max(0, (int)ceil($count * .99) - 1)] ?? 0;
    printf("%-26s requests=%4d errors=%3d p95=%7.0fms p99=%7.0fms\n", $stage, $count, $errors, $p95, $p99);
    return $results;
}

try {
    $test = $database->connection;
    $now = date('Y-m-d H:i:s');
    $expires = date('Y-m-d H:i:s', time() + 3600);
    $studentInsert = $test->prepare('INSERT INTO users (first_name,last_name,email,email_normalized,status,contract,must_change) VALUES (?,?,?,?,?,?,0)');
    $sessionInsert = $test->prepare('INSERT INTO api_session (actor_type,actor_id,token_hash,created_at,last_used_at,expires_at) VALUES (?,?,?,?,?,?)');
    $test->beginTransaction();
    for ($i = 1; $i <= $users; $i++) {
        $email = "load-$i@local.test";
        $studentInsert->execute(['Load', "Student $i", $email, $email, 'active', 'yes']);
        $id = (int)$test->lastInsertId();
        $token = bin2hex(random_bytes(32));
        $sessionInsert->execute(['student', $id, hash('sha256', $token), $now, $now, $expires]);
        $tokens[$id] = $token;
    }
    $test->commit();
    $ids = array_keys($tokens);
    $chat = $test->prepare('INSERT INTO chat (is_group,title,encryption_key,created_at,updated_at,created_by_type,created_by_id) VALUES (1,?,?,?,?,?,?)');
    $chat->execute(['Synthetic load chat', 'load-fixture-key', $now, $now, 'student', $ids[0]]);
    $chatId = (int)$test->lastInsertId();
    $participant = $test->prepare('INSERT INTO chat_participant (chat_id,participant_type,participant_id,joined_at,role) VALUES (?,?,?,?,?)');
    foreach ($ids as $id) $participant->execute([$chatId, 'student', $id, $now, 'member']);

    $database->activate();
    putenv('YII_ENV=dev');
    putenv('YII_DEBUG=0');
    putenv('COOKIE_VALIDATION_KEY=' . bin2hex(random_bytes(32)));
    // PHP's built-in server is single-worker on Windows. Use separate processes.
    for ($i = 0; $i < $workers; $i++) {
        $port = random_int(20000, 47000);
        if (in_array($port, $ports, true)) { $i--; continue; }
        $log = tempnam(sys_get_temp_dir(), 'kiberone-load-');
        $web = $root . '/backend/web';
        $process = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $web, $web . '/index.php'],
            [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $web, null, ['bypass_shell' => true]);
        assertLoad(is_resource($process), 'Unable to start PHP HTTP worker.');
        fclose($pipes[0]);
        $processes[] = $process;
        $logFiles[] = $log;
        $ports[] = $port;
    }
    foreach ($ports as $index => $port) {
        $ready = false;
        for ($attempt=0; $attempt<40; $attempt++) {
            $probe = curl_init("http://127.0.0.1:$port/api/v1/health");
            curl_setopt_array($probe, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2]);
            curl_exec($probe);
            $ready = (int)curl_getinfo($probe, CURLINFO_RESPONSE_CODE) === 200;
            curl_close($probe);
            if ($ready) break;
            usleep(250000);
        }
        assertLoad($ready, 'PHP HTTP worker failed to start.');
    }
    printf("Isolated schema %s; %d users, %d HTTP workers, %d rounds\n", $testName, $users, $workers, $rounds);

    wave('presence heartbeat', array_map(fn($id) => requestSpec($id, 'presence/last-visit', ['online'=>true]), $ids));
    $idleCalls = wave('idle call polling', array_map(
        fn($id) => requestSpec($id, 'chats/calls?call_id=0&after=0&client=' . md5('load-client-' . $id)),
        $ids
    ));
    foreach ($idleCalls as $response) {
        assertLoad(is_array($response) && array_key_exists('call', $response) && $response['call'] === null, 'Unexpected incoming call for synthetic account.');
    }
    $reads = array_fill_keys($ids, []);
    $cursors = array_fill_keys($ids, 0);
    for ($round=1; $round<=$rounds; $round++) {
        $requests = [];
        foreach ($ids as $id) {
            $text = "load-$round-$id";
            $expected[$text] = $id;
            $requests[] = requestSpec($id, 'chats/messages', ['chat_id'=>$chatId,'encrypted_text'=>$text,'client_message_id'=>$text]);
            $requests[] = requestSpec($id, "chats/messages/after?chat_id=$chatId&after_id={$cursors[$id]}&limit=200");
        }
        $results = wave("chat send + poll $round", $requests);
        foreach ($results as $index=>$response) {
            if ($response === null) continue;
            $id = $requests[$index]['user'];
            if ($index % 2 === 0) {
                assertLoad(($response['message']['encrypted_text'] ?? '') === "load-$round-$id", 'Send acknowledgement mismatch.');
                continue;
            }
            foreach ($response['messages'] ?? [] as $message) {
                $mid=(int)$message['id'];
                assertLoad(!isset($reads[$id][$mid]), 'Duplicate message received.');
                $reads[$id][$mid]=$message['encrypted_text'];
                $cursors[$id]=max($cursors[$id],$mid);
            }
        }
    }
    $stored = $test->query('SELECT id,sender_id,encrypted_text FROM message WHERE chat_id=' . $chatId)->fetchAll();
    assertLoad(count($stored) === count($expected), 'Stored message count mismatch.');
    foreach ($stored as $row) {
        assertLoad(($expected[$row['encrypted_text']] ?? 0) === (int)$row['sender_id'], 'Stored message content mismatch.');
    }
    for ($batch=0; $batch<=ceil(count($stored)/200)+1; $batch++) {
        $requests = [];
        foreach ($ids as $id) if (count($reads[$id])<count($stored)) $requests[]=requestSpec($id,"chats/messages/after?chat_id=$chatId&after_id={$cursors[$id]}&limit=200");
        if ($requests===[]) break;
        $results=wave('drain messages', $requests);
        foreach ($results as $index=>$response) {
            if ($response===null) continue;
            $id=$requests[$index]['user'];
            foreach ($response['messages']??[] as $message) {
                $mid=(int)$message['id'];
                assertLoad(!isset($reads[$id][$mid]), 'Duplicate message received.');
                $reads[$id][$mid]=$message['encrypted_text'];
                $cursors[$id]=max($cursors[$id],$mid);
            }
        }
    }
    foreach ($ids as $id) {
        assertLoad(count($reads[$id])===count($stored), "User $id did not receive all messages.");
        assertLoad(count(array_intersect(array_values($reads[$id]),array_keys($expected)))===count($expected), 'Received message payload mismatch.');
    }
    printf("Delivery verified: %d messages x %d recipients.\n",count($stored),$users);

    $storedByText = array_column($stored, 'id', 'encrypted_text');
    $replays = [];
    foreach ($ids as $id) {
        $text = "load-1-$id";
        $spec = requestSpec($id, 'chats/messages', ['chat_id'=>$chatId,'encrypted_text'=>$text,'client_message_id'=>$text]);
        $replays[] = $spec;
        $replays[] = $spec;
    }
    $replayed = wave('duplicate send retries', $replays);
    foreach ($replayed as $index => $response) {
        $text = 'load-1-' . $replays[$index]['user'];
        assertLoad((int)($response['message']['id'] ?? 0) === (int)$storedByText[$text], 'Retry returned a different message.');
    }
    assertLoad((int)$test->query('SELECT COUNT(*) FROM message WHERE chat_id=' . $chatId)->fetchColumn() === count($stored), 'Retries created duplicate messages.');

    wave('refresh presence', array_map(fn($id) => requestSpec($id, 'presence/last-visit', ['online'=>true]), $ids));
    $mixedIds=array_slice($ids,0,$mixed);
    $concurrentSettings = [];
    foreach ($mixedIds as $i => $id) {
        $spec = requestSpec($id, 'students/me/settings', ['scope'=>'webapp','settings'=>['uiRadius'=>($i+1)%25]], 'settings-first-' . $id);
        $concurrentSettings[] = $spec;
        $concurrentSettings[] = $spec;
    }
    wave('concurrent settings saves', $concurrentSettings);
    assertLoad((int)$test->query("SELECT COUNT(*) FROM account_settings WHERE actor_type='student' AND scope='webapp'")->fetchColumn() === $mixed, 'Concurrent settings save created duplicate rows.');
    $requests=[];
    foreach ($mixedIds as $i=>$id) {
        $requests[]=requestSpec($id,'chats?with_latest=1');
        $requests[]=requestSpec($id,'students/me/settings',['scope'=>'webapp','settings'=>['uiRadius'=>$i%25]], 'settings-second-' . $id);
        $requests[]=requestSpec($id,'students/me/typing-results',['attempt_id'=>'typing-load-' . $id,'wpm'=>40+$i%60,'accuracy'=>97,'chars'=>250,'elapsed_ms'=>60000,'mode'=>'time','language'=>'ru']);
        $requests[]=requestSpec($id,'presence/last-visit?user_id='.$ids[($i+1)%count($ids)]);
    }
    $mixedResponses=wave('mixed browsing + writes',$requests);
    foreach ($mixedResponses as $index=>$response) if ($index%4===3) {
        assertLoad(($response['is_online']??false)===true,'Active user reported offline.');
    }
    wave('retry older settings', $concurrentSettings);
    assertLoad((int)$test->query("SELECT COUNT(*) FROM api_inbox WHERE operation='settings.patch'")->fetchColumn() === 2*$mixed, 'Duplicate settings receipt or lost receipt.');
    $typingRetries = [];
    foreach ($mixedIds as $i => $id) $typingRetries[] = $requests[4*$i+2];
    wave('retry typing results', $typingRetries);
    $verify=[];
    foreach($mixedIds as $id){
        $verify[]=requestSpec($id,'students/me/settings');
        $verify[]=requestSpec($id,'students/me/typing-results');
    }
    $verified=wave('read back saved data',$verify);
    foreach($mixedIds as $i=>$id){
        assertLoad(($verified[2*$i]['settings']['uiRadius']??null)===$i%25,'Settings readback mismatch for user '.$id);
        assertLoad(count($verified[2*$i+1]['records'] ?? []) === 1 && (float)$verified[2*$i+1]['records'][0]['wpm'] === (float)(40+$i%60), 'Typing result readback mismatch.');
    }
    assertLoad((int)$test->query('SELECT COUNT(*) FROM student_typing_results')->fetchColumn()===$mixed,'Typing result count mismatch.');
    assertLoad((int)$test->query("SELECT COUNT(*) FROM api_inbox WHERE operation LIKE 'chat.message.send:%'")->fetchColumn() === count($stored), 'Message receipts missing or duplicated.');
    assertLoad((int)$test->query("SELECT COUNT(*) FROM api_inbox WHERE operation='typing.save'")->fetchColumn() === $mixed, 'Typing receipts missing or duplicated.');
    assertLoad((int)$test->query("SELECT COUNT(*) FROM outbox_event WHERE event_type='chat.message.send'")->fetchColumn() === count($stored), 'Message events missing or duplicated.');
    assertLoad((int)$test->query("SELECT COUNT(*) FROM outbox_event WHERE event_type='settings.patch'")->fetchColumn() === 2*$mixed, 'Settings events missing or duplicated.');
    assertLoad((int)$test->query("SELECT COUNT(*) FROM outbox_event WHERE event_type='typing.result.saved'")->fetchColumn() === $mixed, 'Typing events missing or duplicated.');
    assertLoad((int)$test->query('SELECT COUNT(*) FROM outbox_event WHERE delivered_at IS NULL')->fetchColumn() === 0, 'Unprocessed outbox events.');
    $expired = $ids[0];
    $test->prepare('UPDATE users SET last_visit=? WHERE id=?')->execute([date('Y-m-d H:i:s',time()-180),$expired]);
    $expiredResponse = wave('presence expired', [requestSpec($ids[1], 'presence/last-visit?user_id='.$expired)])[0];
    assertLoad(($expiredResponse['is_online'] ?? null) === false, 'Stale presence reported online.');
    wave('presence returns', [requestSpec($expired, 'presence/last-visit', ['online'=>true])]);
    $onlineResponse = wave('presence fresh', [requestSpec($ids[1], 'presence/last-visit?user_id='.$expired)])[0];
    assertLoad(($onlineResponse['is_online'] ?? false) === true, 'Fresh presence reported offline.');
    wave('presence privacy', [requestSpec($expired, 'students/me/settings', ['scope'=>'privacy','settings'=>['allow_messages'=>true,'show_online_status'=>false]])]);
    $hiddenResponse = wave('presence private read', [requestSpec($ids[1], 'presence/last-visit?user_id='.$expired)])[0];
    assertLoad(($hiddenResponse['is_online'] ?? null) === false && ($hiddenResponse['last_visit'] ?? null) === null && ($hiddenResponse['hidden'] ?? false), 'Private presence was disclosed.');
    foreach ($failures as $failure) fwrite(STDERR,$failure."\n");
    assertLoad($failures===[],'Some HTTP requests failed.');
    echo "PASS: all messages, settings and typing results verified.\n";
} catch (Throwable $e) {
    foreach ($failures as $failure) fwrite(STDERR,$failure."\n");
    fwrite(STDERR, 'FAIL: '. $e->getMessage()."\n");
    $runtimeLog = getenv('KIBERONE_TEST_RUNTIME_PATH') . '/logs/app.log';
    if (is_file($runtimeLog)) {
        foreach (array_slice(file($runtimeLog, FILE_IGNORE_NEW_LINES), -500) as $line) {
            if (preg_match('/API exception [a-zA-Z0-9\\\\]+ at [a-zA-Z0-9_.-]+:\d+(?: \(SQLSTATE [A-Z0-9]+, driver code \d+\))?/', $line, $match)
                || preg_match("/'driver_code' => [0-9]+/", $line, $match)) {
                fwrite(STDERR, $match[0] . "\n");
            }
        }
    }
    $failed = true;
} finally {
    foreach ($processes as $process) {
        proc_terminate($process);
        proc_close($process);
    }
    if (!empty($failed)) {
        // Keep only a brief error code; SQL, tokens and account data are not displayed.
        echo "Test failed; synthetic database will be removed.\n";
    }
    foreach ($logFiles as $log) @unlink($log);
    $test = null;
    $database->close();
}
exit(!empty($failed) ? 1 : 0);
