<?php

class FreeObj
{
    public $tag; // 0 = Pure, 1 = Bind
    public $valueOrFa;
    public $binds;

    public function __construct($tag, $valueOrFa, $binds = null)
    {
        $this->tag = $tag;
        $this->valueOrFa = $valueOrFa;
        $this->binds = $binds;
    }
}

class BindLeaf
{
    public $k;
    public function __construct($k)
    {
        $this->k = $k;
    }
}

class BindNode
{
    public $left;
    public $right;
    public function __construct($left, $right)
    {
        $this->left = $left;
        $this->right = $right;
    }
}

$exports['pureImpl'] = function ($a) {
    return new FreeObj(0, $a);
};

$exports['liftF'] = function ($fa) {
    return new FreeObj(1, $fa);
};

$exports['bindImpl'] = function ($free, $continuation) {
    if ($free->binds === null) {
        $newBinds = new BindLeaf($continuation);
    } else {
        $newBinds = new BindNode($free->binds, new BindLeaf($continuation));
    }
    return new FreeObj($free->tag, $free->valueOrFa, $newBinds);
};

$exports['resumePrime'] = function ($onBind, $onPure, $free) {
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
                } elseif ($pendingBinds instanceof BindNode) {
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
            $resume = function ($value) use ($free) {
                return new FreeObj(0, $value, $free->binds);
            };
            $handleBind = $onBind($free->valueOrFa);
            return $handleBind($resume);
        }
    }
};

$exports['BindNode'] = __NAMESPACE__ . '\\BindNode';
$exports['BindLeaf'] = __NAMESPACE__ . '\\BindLeaf';
$exports['FreeObj'] = __NAMESPACE__ . '\\FreeObj';

$exports['bindNodeClass'] = __NAMESPACE__ . '\\BindNode';
$exports['bindLeafClass'] = __NAMESPACE__ . '\\BindLeaf';
$exports['freeObjClass'] = __NAMESPACE__ . '\\FreeObj';

return $exports;
