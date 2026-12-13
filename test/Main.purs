module Test.Main where

import Prelude

import Control.Monad.Free (Free, foldFree, hoistFree, liftF, resume, runFree, runFreeM)
import Control.Monad.Trampoline (Trampoline, delay, done, runTrampoline)
import Data.Coyoneda (liftCoyoneda, lowerCoyoneda)
import Data.Either (Either(..))
import Data.Identity (Identity(..))
import Data.Maybe (Maybe(..))
import Data.Newtype (unwrap)
import Data.Tuple (Tuple(..))
import Data.Yoneda (liftYoneda, lowerYoneda)
import Effect (Effect)
import Effect.Console (log)
import Test.Assert (assertEqual)

data ArithF a
  = Add Int Int (Int -> a)
  | Mul Int Int (Int -> a)

instance functorArithF :: Functor ArithF where
  map f (Add x y k) = Add x y (f <<< k)
  map f (Mul x y k) = Mul x y (f <<< k)

addF :: Int -> Int -> Free ArithF Int
addF x y = liftF (Add x y identity)

mulF :: Int -> Int -> Free ArithF Int
mulF x y = liftF (Mul x y identity)

interpArith :: forall a. ArithF a -> Identity a
interpArith (Add x y k) = Identity (k (x + y))
interpArith (Mul x y k) = Identity (k (x * y))

interpArithStep :: forall a. ArithF a -> a
interpArithStep (Add x y k) = k (x + y)
interpArithStep (Mul x y k) = k (x * y)

deepFree :: Int -> Free Identity Int
deepFree n = go n 0
  where
  go 0 acc = pure acc
  go k acc = do
    x <- liftF (Identity 1)
    go (k - 1) (acc + x)

deepLeftBind :: Int -> Free Identity Int
deepLeftBind n = go n (pure 0)
  where
  go 0 m = m
  go k m = go (k - 1) (m >>= \acc -> pure (acc + 1))

evenT :: Int -> Trampoline Boolean
evenT 0 = done true
evenT n = delay (\_ -> unit) >>= \_ -> oddT (n - 1)

oddT :: Int -> Trampoline Boolean
oddT 0 = done false
oddT n = delay (\_ -> unit) >>= \_ -> evenT (n - 1)

main :: Effect Unit
main = do
  log "Control.Monad.Free: foldFree, runFree, runFreeM, resume, hoistFree"
  let
    prog = do
      a <- addF 10 20
      b <- mulF a 3
      addF b 9
  assertEqual { expected: 99, actual: unwrap (foldFree interpArith prog) }
  assertEqual { expected: 99, actual: runFree interpArithStep prog }
  assertEqual { expected: Just 99, actual: runFreeM (\step -> Just (interpArithStep step)) prog }

  case resume (pure 42 :: Free ArithF Int) of
    Right n -> assertEqual { expected: 42, actual: n }
    Left _ -> assertEqual { expected: 42, actual: -1 }

  let hoisted = hoistFree (\f -> Identity (interpArithStep f)) prog
  assertEqual { expected: 99, actual: runFree unwrap hoisted }

  log "Control.Monad.Free: stack-safe deep right- and left-associated binds (10000 steps)"
  assertEqual { expected: 10000, actual: runFree unwrap (deepFree 10000) }
  assertEqual { expected: 10000, actual: runFree unwrap (deepLeftBind 10000) }

  log "Control.Monad.Trampoline: stack-safe mutual recursion (10000 steps)"
  assertEqual { expected: true, actual: runTrampoline (evenT 10000) }
  assertEqual { expected: false, actual: runTrampoline (evenT 9999) }
  assertEqual { expected: true, actual: runTrampoline (oddT 9999) }

  log "Data.Yoneda and Data.Coyoneda"
  let
    y = map (_ * 2) (map (_ + 1) (liftYoneda (Just 20)))
    cy = map (_ * 2) (map (_ + 1) (liftCoyoneda (Tuple "k" 20)))
  assertEqual { expected: Just 42, actual: lowerYoneda y }
  assertEqual { expected: Tuple "k" 42, actual: lowerCoyoneda cy }

  log "All Control.Monad.Free tests passed."
