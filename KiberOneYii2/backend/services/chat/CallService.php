<?php

namespace backend\services\chat;

use app\models\Chat;
use backend\services\security\RateLimitService;
use backend\services\settings\PrivacySettingsService;
use Yii;
use yii\db\Connection;
use yii\db\IntegrityException;
use yii\db\Query;
use yii\web\BadRequestHttpException;
use yii\web\ConflictHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\TooManyRequestsHttpException;

final class CallService
{
    private const RING_SECONDS = 45;
    private const HEARTBEAT_SECONDS = 90;
    private const HEARTBEAT_INTERVAL = 8;
    private const MAX_CANDIDATES_PER_REQUEST = 24;
    private const MAX_SIGNALS = 512;
    private Connection $db;

    public function __construct()
    {
        $this->db = Yii::$app->db;
    }

    public function start(int $actor, int $chatId, string $kind, string $client): array
    {
        $this->validateClient($client);
        $chat = Chat::findOne($chatId);
        $members = (new ChatParticipantService())->activeChatUserIds($chatId);
        if (!$chat || $chat->is_group || count($members) !== 2 || !in_array($actor, $members, true)) {
            throw new ForbiddenHttpException('Звонок доступен участникам личного чата.');
        }
        if (!in_array($kind, ['audio', 'video'], true)) {
            throw new BadRequestHttpException('Неизвестный вид звонка.');
        }
        if (!(new RateLimitService())->hit('chat_call_start', (string)$actor, 10, 60)) {
            throw new TooManyRequestsHttpException('Слишком много попыток звонка. Повторите через минуту.');
        }
        $callee = (int)array_values(array_diff($members, [$actor]))[0];
        $this->db->createCommand()->delete('{{%chat_call}}', ['<', 'ended_at', time() - 86400])->execute();
        $now = time();
        $stale = (new Query())->select('id')->from('{{%chat_call}}')->where(['ended_at' => null])->andWhere(['or',
            ['and', ['state' => 'ringing'], ['<=', 'created_at', $now - self::RING_SECONDS]],
            ['and', ['state' => 'accepted'], ['or', ['<=', 'caller_seen', $now - self::HEARTBEAT_SECONDS], ['<=', 'callee_seen', $now - self::HEARTBEAT_SECONDS]]],
        ])->limit(20)->column($this->db);
        $ids = array_unique(array_filter(array_merge([$this->activeId($actor), $this->activeId($callee)], $stale)));
        foreach ($ids as $id) {
            $existing = $this->db->transaction(function () use ($id): ?array {
                $call = $this->locked((int)$id);
                return $call ? $this->expire($call) : null;
            });
            if ($existing && !$existing['ended_at'] && (int)$existing['caller_id'] === $actor &&
                (int)$existing['chat_id'] === $chatId && $existing['caller_client'] === $client && $existing['kind'] === $kind) {
                return $this->response($existing, $actor, $client);
            }
        }
        try {
            return $this->db->transaction(function () use ($actor, $callee, $chatId, $kind, $client): array {
                if (!(new PrivacySettingsService())->canReceiveCall($callee)) {
                    throw new ForbiddenHttpException('Собеседник отключил входящие звонки.');
                }
                $now = time();
                $this->db->createCommand()->insert('{{%chat_call}}', [
                    'chat_id' => $chatId, 'caller_id' => $actor, 'callee_id' => $callee,
                    'caller_client' => $client, 'kind' => $kind, 'state' => 'ringing',
                    'created_at' => $now, 'caller_seen' => $now, 'callee_seen' => $now,
                ])->execute();
                $id = (int)$this->db->getLastInsertID();
                $users = [$actor, $callee];
                sort($users);
                foreach ($users as $user) {
                    $this->db->createCommand()->insert('{{%chat_call_slot}}', ['user_id' => $user, 'call_id' => $id])->execute();
                }
                return $this->response($this->locked($id), $actor, $client);
            });
        } catch (IntegrityException $error) {
            if ((int)($error->errorInfo[1] ?? 0) === 1062) {
                throw new ConflictHttpException('Вы или собеседник уже участвуете в звонке.');
            }
            throw $error;
        }
    }

    public function poll(int $actor, int $id, string $client, int $after): array
    {
        $this->validateClient($client);
        $discover = $id === 0;
        $id = $id ?: $this->activeId($actor);
        if (!$id) return ['call' => null, 'signals' => []];
        return $this->db->transaction(function () use ($actor, $id, $client, $after, $discover): array {
            $call = $this->locked($id);
            if (!$call) return ['call' => null, 'signals' => []];
            $this->assertParty($call, $actor);
            $call = $this->expire($call);
            if (!$this->canSee($call, $actor, $client)) return ['call' => null, 'signals' => []];
            if (!$call['ended_at'] && $this->owns($call, $actor, $client)) {
                $column = (int)$call['caller_id'] === $actor ? 'caller_seen' : 'callee_seen';
                $now = time();
                if ($now - (int)$call[$column] >= self::HEARTBEAT_INTERVAL) {
                    $this->db->createCommand()->update('{{%chat_call}}', [$column => $now], ['id' => $id])->execute();
                }
            }
            $result = $this->response($call, $actor, $client);
            if ($discover && $call['state'] === 'ringing') {
                $chat = Chat::findOne((int)$call['chat_id']);
                if ($chat) $result['call']['peer_name'] = (new ChatService())->chatDisplayName($chat, $actor);
            }
            if ($call['state'] === 'accepted' && $this->owns($call, $actor, $client)) {
                $rows = (new Query())->from('{{%chat_call_signal}}')->where(['call_id' => $id])
                    ->andWhere(['<>', 'sender_id', $actor])->andWhere(['>', 'id', max(0, $after)])
                    ->orderBy(['id' => SORT_ASC])->limit(128)->all($this->db);
                $result['signals'] = array_map(static fn(array $row): array => [
                    'id' => (int)$row['id'], 'kind' => $row['kind'], 'payload' => json_decode($row['payload'], true, 16, JSON_THROW_ON_ERROR),
                ], $rows);
            }
            return $result;
        });
    }

    public function act(int $actor, int $id, string $client, string $operation, array $data): array
    {
        $this->validateClient($client);
        $result = $this->db->transaction(function () use ($actor, $id, $client, $operation, $data): ?array {
            $call = $this->locked($id);
            if (!$call) throw new BadRequestHttpException('Звонок не найден.');
            $this->assertParty($call, $actor);
            $call = $this->expire($call);
            if (!$this->canSee($call, $actor, $client)) return null;
            if ($call['ended_at']) return $this->response($call, $actor, $client);
            $incoming = (int)$call['callee_id'] === $actor && $call['state'] === 'ringing';
            if ($operation === 'accept' && $incoming) {
                $this->db->createCommand()->update('{{%chat_call}}', [
                    'state' => 'accepted', 'callee_client' => $client, 'callee_seen' => time(),
                ], ['id' => $id])->execute();
                $call = $this->locked($id);
            } elseif ($operation === 'decline' && $incoming) {
                $call = $this->finish($call, 'declined');
            } elseif ($operation === 'end' && $this->owns($call, $actor, $client)) {
                $call = $this->finish($call, 'ended');
            } elseif ($operation === 'signal' && $call['state'] === 'accepted' && $this->owns($call, $actor, $client)) {
                $this->signal($id, $actor, $data);
            } elseif ($operation !== 'accept' || !$this->owns($call, $actor, $client) || $call['state'] !== 'accepted') {
                throw new ConflictHttpException('Действие недоступно для этого звонка.');
            }
            return $this->response($call, $actor, $client);
        });
        if ($result === null) {
            throw new ConflictHttpException('Звонок открыт на другом устройстве.');
        }
        return $result;
    }

    private function signal(int $id, int $actor, array $data): void
    {
        $kind = $data['kind'] ?? '';
        $extra = $data['candidates'] ?? [];
        if (!in_array($kind, ['offer', 'answer', 'candidate'], true) || !is_array($extra)
            || !array_is_list($extra) || count($extra) >= self::MAX_CANDIDATES_PER_REQUEST
            || ($kind !== 'candidate' && $extra)) {
            throw new BadRequestHttpException('Некорректный сигнал WebRTC.');
        }

        // Для старых клиентов каждый ICE-кандидат остаётся отдельным сигналом с собственным курсором.
        $rows = [];
        $size = 0;
        foreach ([$data, ...$extra] as $signal) {
            if (!is_array($signal)) throw new BadRequestHttpException('Некорректный сигнал WebRTC.');
            $key = $signal['signal_key'] ?? null;
            $payload = $signal['payload'] ?? null;
            if (!is_string($key) || !is_array($payload)) {
                throw new BadRequestHttpException('Некорректный сигнал WebRTC.');
            }
            $this->validateClient($key);
            if ($kind === 'candidate' ? !is_string($payload['candidate'] ?? null) :
                ($payload['type'] ?? null) !== $kind || !is_string($payload['sdp'] ?? null)) {
                throw new BadRequestHttpException('Некорректное содержимое сигнала.');
            }
            $json = json_encode($payload, JSON_THROW_ON_ERROR);
            $size += strlen($json);
            $rows[$key] = [$id, $actor, $key, $kind, $json];
        }
        if ($size > 48000) {
            throw new BadRequestHttpException('Превышен размер сигналов звонка.');
        }

        // Строка звонка уже заблокирована. Повтор после потери HTTP-ответа безопасен.
        $existing = (new Query())->select('signal_key')->from('{{%chat_call_signal}}')
            ->where(['call_id' => $id, 'sender_id' => $actor])->column($this->db);
        $pending = array_diff_key($rows, array_flip($existing));
        if (count($existing) + count($pending) > self::MAX_SIGNALS) {
            throw new BadRequestHttpException('Превышено количество сигналов звонка.');
        }
        if ($pending) {
            $this->db->createCommand()->batchInsert('{{%chat_call_signal}}',
                ['call_id', 'sender_id', 'signal_key', 'kind', 'payload'], array_values($pending))->execute();
        }
    }

    private function activeId(int $actor): int
    {
        return (int)(new Query())->select('call_id')->from('{{%chat_call_slot}}')->where(['user_id' => $actor])->scalar($this->db);
    }

    private function locked(int $id): ?array
    {
        return $this->db->createCommand('SELECT * FROM {{%chat_call}} WHERE id = :id FOR UPDATE', [':id' => $id])->queryOne() ?: null;
    }

    private function assertParty(array $call, int $actor): void
    {
        if (!in_array($actor, [(int)$call['caller_id'], (int)$call['callee_id']], true)) {
            throw new ForbiddenHttpException('Нет доступа к звонку.');
        }
    }

    private function owns(array $call, int $actor, string $client): bool
    {
        return $client === ((int)$call['caller_id'] === $actor ? $call['caller_client'] : $call['callee_client']);
    }

    private function canSee(array $call, int $actor, string $client): bool
    {
        return $this->owns($call, $actor, $client) || ((int)$call['callee_id'] === $actor && !$call['callee_client']);
    }

    private function expire(array $call): array
    {
        if ($call['ended_at']) return $call;
        $now = time();
        $members = new ChatParticipantService();
        $ids = $members->activeChatUserIds((int)$call['chat_id']);
        if (count($ids) !== 2 || !in_array((int)$call['caller_id'], $ids, true)
            || !in_array((int)$call['callee_id'], $ids, true)) {
            return $this->finish($call, 'ended');
        }
        if (!(new PrivacySettingsService())->canReceiveCall((int)$call['callee_id'])) {
            return $this->finish($call, 'ended');
        }
        if ($call['state'] === 'ringing' && $now - (int)$call['created_at'] >= self::RING_SECONDS) {
            return $this->finish($call, 'missed');
        }
        if ($call['state'] === 'accepted' && $now - min((int)$call['caller_seen'], (int)$call['callee_seen']) >= self::HEARTBEAT_SECONDS) {
            return $this->finish($call, 'ended');
        }
        return $call;
    }

    private function finish(array $call, string $state): array
    {
        $id = (int)$call['id'];
        $changes = ['state' => $state, 'ended_at' => time()];
        $this->db->createCommand()->update('{{%chat_call}}', $changes, ['id' => $id])->execute();
        $this->db->createCommand()->delete('{{%chat_call_slot}}', ['call_id' => $id])->execute();
        $this->db->createCommand()->delete('{{%chat_call_signal}}', ['call_id' => $id])->execute();
        return array_replace($call, $changes);
    }

    private function response(array $call, int $actor, string $client): array
    {
        $caller = (int)$call['caller_id'] === $actor;
        return ['call' => [
            'id' => (int)$call['id'], 'chat_id' => (int)$call['chat_id'],
            'peer_id' => (int)($caller ? $call['callee_id'] : $call['caller_id']),
            'direction' => $caller ? 'outgoing' : 'incoming', 'kind' => $call['kind'], 'state' => $call['state'],
            'owned' => $this->owns($call, $actor, $client),
        ], 'signals' => [], 'ice_servers' => $call['state'] === 'accepted' && $this->owns($call, $actor, $client)
            ? $this->iceServers($actor) : [], 'candidate_batch' => true];
    }

    private function iceServers(int $actor): array
    {
        $servers = [['urls' => 'stun:stun.l.google.com:19302']];
        $urls = array_values(array_filter(array_map('trim', explode(',', (string)getenv('WEBRTC_TURN_URLS'))),
            static fn(string $url): bool => str_starts_with($url, 'turn:') || str_starts_with($url, 'turns:')));
        $secret = (string)getenv('WEBRTC_TURN_SECRET');
        if ($urls && $secret !== '') {
            $username = (time() + 3600) . ':' . $actor;
            $servers[] = ['urls' => $urls, 'username' => $username, 'credential' => base64_encode(hash_hmac('sha1', $username, $secret, true))];
        }
        return $servers;
    }

    private function validateClient(string $value): void
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $value)) throw new BadRequestHttpException('Некорректный идентификатор клиента.');
    }
}
