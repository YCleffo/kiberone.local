<?php

namespace backend\services\auth;

use app\models\AdminNotifications;
use app\models\MediaAsset;
use backend\components\auth\PrincipalResolver;
use backend\services\chat\ChatParticipantService;
use yii\db\Connection;
use yii\db\Expression;
use yii\db\Query;

final class AccountDeletionCleanup
{
    /** Remove private state within the same transaction that deletes the identity. */
    public function purge(Connection $db, string $type, int $id): void
    {
        $actor = ['actor_type' => $type, 'actor_id' => $id];
        foreach (['api_session', 'account_settings', 'password_reset_token', 'email_change_challenge', 'api_inbox'] as $table) {
            $db->createCommand()->delete($table, $actor)->execute();
        }

        // Переписи киберонов: история ученика удаляется вместе с ним (как FK CASCADE),
        // ссылки на сотрудника обнуляются (как FK SET NULL).
        if ($type === PrincipalResolver::ACTOR_STUDENT) {
            $db->createCommand()->delete('cyberon_recalibration', ['student_id' => $id])->execute();
        } elseif ($type === PrincipalResolver::ACTOR_STAFF) {
            $db->createCommand()->update('cyberon_recalibration', ['created_by_staff_id' => null], ['created_by_staff_id' => $id])->execute();
        }

        $recipients = $type === PrincipalResolver::ACTOR_STAFF
            ? [AdminNotifications::RECIPIENT_STAFF, AdminNotifications::RECIPIENT_ADMIN]
            : [$type];
        $db->createCommand()->delete('admin_notifications', ['recipient_type' => $recipients, 'recipient_id' => $id])->execute();

        if ($type === PrincipalResolver::ACTOR_STAFF || $type === PrincipalResolver::ACTOR_STUDENT) {
            $chatUserId = $type === PrincipalResolver::ACTOR_STAFF ? ChatParticipantService::ADMIN_CHAT_ID_OFFSET + $id : $id;
            $db->createCommand()->delete('chat_participant', ['participant_type' => $type, 'participant_id' => $id])->execute();
            $db->createCommand()->delete('message_status', ['or', ['reader_type' => $type, 'reader_principal_id' => $id], ['user_id' => $chatUserId]])->execute();
            $db->createCommand()->delete('message', ['or', ['sender_type' => $type, 'sender_principal_id' => $id], ['sender_id' => $chatUserId]])->execute();
            $db->createCommand()->delete('chat_call', ['and', ['ended_at' => null], ['or', ['caller_id' => $chatUserId], ['callee_id' => $chatUserId]]])->execute();
            $db->createCommand()->update('gartic_tasks', [
                'status' => 'skipped',
                'completed_at' => date('Y-m-d H:i:s'),
            ], ['actor_type' => $type, 'actor_id' => $id, 'status' => 'pending'])->execute();
            $db->createCommand()->delete('gartic_players', ['actor_type' => $type, 'actor_id' => $id])->execute();
            $db->createCommand()->delete('gartic_games', [
                'not exists', (new Query())->select(new Expression('1'))->from('gartic_players')->where('gartic_players.game_id = gartic_games.id'),
            ])->execute();
        }

        // Revoke unreferenced files. Media linked to content, including another participant's chat icon,
        // remains available under its original content's authorization rules.
        $db->createCommand()->update('media_asset', [
            'status' => MediaAsset::STATUS_EXPIRED,
            'expires_at' => date('Y-m-d H:i:s'),
        ], [
            'and',
            ['owner_type' => $type, 'owner_id' => $id, 'status' => [MediaAsset::STATUS_PENDING, MediaAsset::STATUS_UPLOADED, MediaAsset::STATUS_ATTACHED]],
            ['not exists', (new Query())->select(new Expression('1'))->from('message_attachment')->where('message_attachment.media_asset_id = media_asset.id')],
            ['not exists', (new Query())->select(new Expression('1'))->from('homework_media_attachment')->where('homework_media_attachment.media_asset_id = media_asset.id')],
            ['not exists', (new Query())->select(new Expression('1'))->from('homework_submission_attachment')->where('homework_submission_attachment.media_asset_id = media_asset.id')],
            ['not exists', (new Query())->select(new Expression('1'))->from('chat')->where("chat.icon = CONCAT('chat-asset-icon:', media_asset.id) OR chat.icon = media_asset.storage_key")],
            ['not exists', (new Query())->select(new Expression('1'))->from('admins')->where('admins.avatar = media_asset.storage_key')],
            ['not exists', (new Query())->select(new Expression('1'))->from('users')->where('users.avatar = media_asset.storage_key')],
            ['not exists', (new Query())->select(new Expression('1'))->from('parents')->where('parents.avatar = media_asset.storage_key')],
        ])->execute();
    }
}
