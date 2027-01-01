<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * 按当前归属者过滤查询、给新模型写入归属字段。
 *
 * 用法：
 *   Owner::scope(Attempt::where('exam_id', $examId))
 *   Owner::apply($attempt)   // 创建前设置 user_id / guest_id
 *   Owner::with('attempts')  // 预加载时同样按归属过滤
 */
class Owner
{
    public static function context(): OwnerContext
    {
        return app(OwnerContext::class);
    }

    /**
     * @template TQuery of Builder|Relation
     *
     * @param  TQuery  $query  查询构造器，或 with() 闭包里拿到的关联对象（HasMany 等）
     * @return TQuery
     */
    public static function scope(Builder|Relation $query, ?string $table = null): Builder|Relation
    {
        $ctx = self::context();
        $col = fn (string $c) => $table ? "{$table}.{$c}" : $c;

        if ($ctx->userId !== null) {
            return $query->where($col('user_id'), $ctx->userId);
        }
        if ($ctx->guestId !== null) {
            return $query->whereNull($col('user_id'))->where($col('guest_id'), $ctx->guestId);
        }

        return $query->whereNull($col('user_id'))->whereNull($col('guest_id'));
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @return TModel
     */
    public static function apply(Model $model): Model
    {
        foreach (self::context()->attributes() as $key => $value) {
            $model->setAttribute($key, $value);
        }

        return $model;
    }

    /**
     * 当前请求是否对该行拥有归属权。
     */
    public static function owns(Model $model): bool
    {
        $ctx = self::context();

        if ($ctx->userId !== null) {
            return (int) $model->user_id === $ctx->userId;
        }

        // 既无登录也无游客标识时落入匿名公共桶（user_id / guest_id 均为空），
        // 用于兼容未携带身份的访问；官方展示卷不通过 owns 判定归属，在 Presenter 中单独排除。
        return $model->user_id === null && (string) ($model->guest_id ?? '') === (string) ($ctx->guestId ?? '');
    }

    /**
     * 模型不存在或不属于当前归属者时按 404 处理，避免越权访问他人数据。
     */
    public static function ensure(Model $model): void
    {
        if (! self::owns($model)) {
            abort(404, '记录不存在或无权访问。');
        }
    }
}
