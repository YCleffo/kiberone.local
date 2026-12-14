<?php

namespace backend\components\crud;

use yii\db\ActiveRecord;

final class RecordAuthorshipConfig
{
    /**
     * @return array<int,array<string,mixed>>
     */
    public static function gridColumns(): array
    {
        return [
            self::staffColumn('updatedByStaff', 'Кто изменил'),
            [
                'attribute' => 'updated_at',
                'label' => 'Когда изменено',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function detailAttributes(): array
    {
        return [
            self::staffColumn('createdByStaff', 'Кто создал'),
            [
                'attribute' => 'created_at',
                'label' => 'Когда создано',
                'format' => ['datetime', 'php:d.m.Y H:i:s'],
            ],
            self::staffColumn('updatedByStaff', 'Кто изменил'),
            [
                'attribute' => 'updated_at',
                'label' => 'Когда изменено',
                'format' => ['datetime', 'php:d.m.Y H:i:s'],
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function staffColumn(string $relation, string $label): array
    {
        return [
            'label' => $label,
            'value' => static function (ActiveRecord $model) use ($relation): string {
                $staff = $model->{$relation};
                if ($staff === null) {
                    return 'Неизвестно';
                }

                $name = trim((string)$staff->first_name . ' ' . (string)$staff->last_name);
                return $name !== '' ? $name : 'Сотрудник #' . $staff->id;
            },
        ];
    }
}
