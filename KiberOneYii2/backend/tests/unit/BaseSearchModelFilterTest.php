<?php

namespace backend\tests\unit;

use app\models\BaseSearchModel;
use PHPUnit\Framework\TestCase;
use yii\base\Model;
use yii\db\ActiveQuery;
use yii\db\Connection;

/**
 * Семантика фильтров строки GridView: фильтры не граница валидации —
 * нечисловые значения для integer-атрибутов игнорируются, поиск не проваливается.
 */
final class BaseSearchModelFilterTest extends TestCase
{
    private const FORM = 'StubSearch';

    public function testNonNumericIntegerFilterIsIgnoredAndSearchStillApplied(): void
    {
        $model = $this->makeModel();
        $provider = BaseSearchModel::search(
            $model,
            $this->makeQuery(),
            [self::FORM => ['id' => 'abc', 'name' => 'Ann']],
            ['id'],
            ['name'],
            self::FORM
        );

        self::assertFalse($model->hasErrors(), 'Фильтр не должен порождать ошибки валидации');
        self::assertNull($model->id, 'Нечисловое значение integer-фильтра должно отбрасываться');
        self::assertSame('Ann', $model->name);

        $where = var_export($provider->query->where, true);
        self::assertStringNotContainsString("'id'", $where, 'Отброшенный фильтр не должен попадать в запрос');
        self::assertStringContainsString("'like'", $where, 'Валидный фильтр применяется даже при мусоре рядом');
        self::assertStringContainsString("'name'", $where);
    }

    public function testNumericIntegerFilterIsApplied(): void
    {
        $model = $this->makeModel();
        $provider = BaseSearchModel::search(
            $model,
            $this->makeQuery(),
            [self::FORM => ['id' => '12']],
            ['id'],
            ['name'],
            self::FORM
        );

        self::assertFalse($model->hasErrors());
        self::assertSame('12', $model->id);

        $where = var_export($provider->query->where, true);
        self::assertStringContainsString("'id'", $where);
        self::assertStringNotContainsString("'like'", $where, 'Пустой like-фильтр не должен попадать в запрос');
    }

    public function testEmptyParamsProduceNoFiltersAndNoErrors(): void
    {
        $model = $this->makeModel();
        $provider = BaseSearchModel::search($model, $this->makeQuery(), [], ['id'], ['name'], self::FORM);

        self::assertFalse($model->hasErrors());
        self::assertEmpty($provider->query->where);
    }

    public function testUnsafeAttributesAreNotLoaded(): void
    {
        $model = $this->makeModel();
        $provider = BaseSearchModel::search(
            $model,
            $this->makeQuery(),
            [self::FORM => ['name' => 'Ann', 'secret' => 'x']],
            ['id'],
            ['name'],
            self::FORM
        );

        self::assertFalse($model->hasErrors());
        $where = var_export($provider->query->where, true);
        self::assertStringNotContainsString('secret', $where);
    }

    private function makeQuery(): ActiveQuery
    {
        return new ActiveQuery(new Connection(['dsn' => 'sqlite::memory:']));
    }

    private function makeModel(): Model
    {
        return new class extends Model {
            public ?string $id = null;

            public ?string $name = null;

            public function rules(): array
            {
                return [
                    [['id'], 'integer'],
                    [['name'], 'safe'],
                ];
            }
        };
    }
}