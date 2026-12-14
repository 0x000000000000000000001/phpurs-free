<?php
declare(strict_types=1);

namespace Control\Monad\Free;

final class FreeObj
{
    public function __construct(
        public int $tag, // 0 = Pure, 1 = Bind
        public mixed $valueOrFa,
        public BindLeaf|BindNode|null $binds = null,
    ) {}
}

final class BindLeaf
{
    public function __construct(
        public mixed $k,
    ) {}
}

final class BindNode
{
    public function __construct(
        public BindLeaf|BindNode $left,
        public BindLeaf|BindNode $right,
    ) {}
}

const bindNodeClass = BindNode::class;
const bindLeafClass = BindLeaf::class;
const freeObjClass = FreeObj::class;

function pureImpl(mixed $a): FreeObj
{
    return new FreeObj(0, $a);
}

function liftF(mixed $fa): FreeObj
{
    return new FreeObj(1, $fa);
}

function bindImpl(FreeObj $free, callable $continuation): FreeObj
{
    if ($free->binds === null) {
        $newBinds = new BindLeaf($continuation);
    } else {
        $newBinds = new BindNode($free->binds, new BindLeaf($continuation));
    }
    return new FreeObj($free->tag, $free->valueOrFa, $newBinds);
}

function resumePrime(callable $onBind, callable $onPure, FreeObj $free): mixed
{
    while (true) {
        if ($free->tag === 0) {
            // Pure
            $pendingBinds = $free->binds;
            $rightBranches = [];
            $continuation = null;

            // The leftmost leaf is the next continuation; keep its right siblings.
            while ($pendingBinds !== null) {
                if ($pendingBinds instanceof BindLeaf) {
                    $continuation = $pendingBinds->k;
                    break;
                }
                if ($pendingBinds instanceof BindNode) {
                    $rightBranches[] = $pendingBinds->right;
                    $pendingBinds = $pendingBinds->left;
                }
            }

            if ($continuation === null) {
                return $onPure($free->valueOrFa);
            }

            $remainingBinds = null;
            foreach ($rightBranches as $branch) {
                if ($remainingBinds === null) {
                    $remainingBinds = $branch;
                } else {
                    $remainingBinds = new BindNode($branch, $remainingBinds);
                }
            }

            $nextFree = $continuation($free->valueOrFa);

            if ($nextFree->binds === null) {
                $newBinds = $remainingBinds;
            } elseif ($remainingBinds === null) {
                $newBinds = $nextFree->binds;
            } else {
                $newBinds = new BindNode($nextFree->binds, $remainingBinds);
            }

            $free = new FreeObj($nextFree->tag, $nextFree->valueOrFa, $newBinds);
        } else {
            // Lift
            $resume = static fn(mixed $value): FreeObj => new FreeObj(0, $value, $free->binds);
            $handleBind = $onBind($free->valueOrFa);
            return $handleBind($resume);
        }
    }
}
