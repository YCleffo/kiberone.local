<?php

namespace backend\services\chat;

final class ChatResponseFactory
{
    /**
     * @param array<string,mixed> $result
     * @return array{success:bool,status:int,data?:array<string,mixed>,code?:string,message?:string,details?:array}
     */
    public function present(array $result, string $defaultCode, string $defaultMessage, string $forbiddenCode = 'chat_forbidden'): array
    {
        $status = (int)($result['_status'] ?? (!empty($result['success']) ? 200 : 400));

        if (empty($result['success'])) {
            return [
                'success' => false,
                'status' => $status,
                'code' => (string)($result['code'] ?? ($status === 403 ? $forbiddenCode : $defaultCode)),
                'message' => (string)($result['message'] ?? $defaultMessage),
                'details' => (array)($result['details'] ?? []),
            ];
        }

        unset($result['success'], $result['_status']);

        return [
            'success' => true,
            'status' => $status,
            'data' => $result,
        ];
    }
}
