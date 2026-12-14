import { useCallback, useEffect, useRef, useState } from "react";
import { useMutation, useQueryClient } from "@tanstack/react-query";
import { useNavigate } from "react-router-dom";
import {
  Check,
  Home,
  Play,
  Trophy,
  Volume2,
  VolumeX,
} from "lucide-react";
import { claimGameReward, voucherKeys } from "@/features/order/voucher/services/voucherService";
import { getApiMessage } from "@/core/utils/apiClient";
import { formatPrice } from "@/shared/utils/utils";
import { buildMemoryDeck, MEMORY_MATCH_ROUNDS } from "./memoryMatch";

const CARD_BACK =
  "border-2 border-[#171717] bg-white text-[#171717] shadow-[4px_4px_0_#171717] hover:-translate-y-0.5 hover:shadow-[6px_6px_0_#171717]";
const CONFETTI_COLORS = ["#171717", "#525252", "#a3a3a3", "#e5e5e5"];
const CONFETTI_PIECES = Array.from({ length: 48 }, (_, index) => ({
  left: `${(index * 37) % 100}%`,
  color: CONFETTI_COLORS[index % CONFETTI_COLORS.length],
  delay: `${(index % 9) * 0.11}s`,
  drift: `${((index % 7) - 3) * 24}px`,
  shape: index % 3 === 0 ? "50%" : "2px",
}));
const PIXEL_PARTICLES = Array.from({ length: 36 }, (_, index) => ({
  left: `${(index * 37) % 100}%`,
  top: `${(index * 61) % 100}%`,
  size: `${6 + (index % 4) * 4}px`,
  delay: `${-((index % 9) * 0.7)}s`,
  duration: `${7 + (index % 6)}s`,
  opacity: 0.12 + (index % 4) * 0.08,
}));
const GAME_STYLE = `
  @keyframes pixel-drift {
    0%, 100% { transform: translate3d(0, 0, 0); }
    50% { transform: translate3d(0, -22px, 0); }
  }
  @keyframes memory-confetti-fall {
    0% { transform: translate3d(0, -12vh, 0) rotate(0deg); opacity: 1; }
    100% { transform: translate3d(var(--drift), 100vh, 0) rotate(720deg); opacity: 0; }
  }
  @keyframes memory-match-bounce {
    0%, 100% { transform: scale(1); }
    45% { transform: scale(1.09); }
  }
  @media (prefers-reduced-motion: reduce) {
    .memory-pixel { animation: none !important; }
  }
`;

function voucherValue(voucher) {
  if (!voucher) return "";
  if (
    voucher.discountTarget === "shipping" &&
    voucher.discountType === "percentage" &&
    Number(voucher.discountValue) >= 100
  ) {
    return "Gratis ongkir";
  }
  return voucher.discountType === "percentage"
    ? `${voucher.discountValue}%`
    : formatPrice(voucher.discountValue);
}

function GameHome({ onStart, onExit }) {
  return (
    <main className="fixed inset-0 z-[60] flex h-[100dvh] w-screen items-center justify-center overflow-hidden bg-white">
      <style>{GAME_STYLE}</style>
      <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden">
        {PIXEL_PARTICLES.map((pixel, index) => (
          <span
            key={index}
            className="memory-pixel absolute bg-neutral-200"
            style={{
              left: pixel.left,
              top: pixel.top,
              width: pixel.size,
              height: pixel.size,
              opacity: pixel.opacity,
              animation: `pixel-drift ${pixel.duration} ${pixel.delay} ease-in-out infinite`,
            }}
          />
        ))}
      </div>
      <button
        type="button"
        onClick={onExit}
        aria-label="Kembali ke profil"
        className="absolute left-4 top-4 z-10 flex h-10 w-10 items-center justify-center text-black transition hover:bg-neutral-100"
      >
        <Home size={17} />
      </button>
      <button
        type="button"
        onClick={onStart}
        className="relative z-10 inline-flex min-h-16 items-center gap-3 border-4 border-black bg-white px-8 py-4 font-mono text-lg font-black uppercase tracking-widest text-black shadow-[6px_6px_0_#171717] transition hover:-translate-y-0.5 hover:shadow-[8px_8px_0_#171717] active:translate-x-1 active:translate-y-1 active:shadow-[2px_2px_0_#171717] sm:px-10 sm:text-xl"
      >
        <Play size={20} fill="currentColor" />
        Mulai
      </button>
    </main>
  );
}

export default function GameMatchPage() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [started, setStarted] = useState(false);
  const [round, setRound] = useState(1);
  const [deck, setDeck] = useState(() => buildMemoryDeck(1));
  const [flipped, setFlipped] = useState([]);
  const [matched, setMatched] = useState([]);
  const [timeLeft, setTimeLeft] = useState(MEMORY_MATCH_ROUNDS[0].seconds);
  const [roundTransition, setRoundTransition] = useState(false);
  const [gameWon, setGameWon] = useState(false);
  const [gameOver, setGameOver] = useState(false);
  const [bonusVisible, setBonusVisible] = useState(false);
  const [muted, setMuted] = useState(false);
  const [reward, setReward] = useState(null);
  const [rewardError, setRewardError] = useState("");

  const mutedRef = useRef(muted);
  const openCardsRef = useRef([]);
  const matchedRef = useRef([]);
  const lockRef = useRef(false);
  const gameEndedRef = useRef(false);
  const rewardRequestedRef = useRef(false);
  const gameGenerationRef = useRef(0);
  const deadlineRef = useRef(0);
  const audioContextRef = useRef(null);
  const mismatchTimeoutRef = useRef(null);
  const transitionTimeoutRef = useRef(null);
  const bonusTimeoutRef = useRef(null);

  const { mutate: claimReward, reset: resetReward, isPending: isClaiming } = useMutation({
    mutationFn: claimGameReward,
    onSuccess: (claimed, gameGeneration) => {
      queryClient.invalidateQueries({ queryKey: voucherKeys.mine() });
      if (gameGeneration !== gameGenerationRef.current) return;
      setReward(claimed);
      setRewardError("");
    },
    onError: (error, gameGeneration) => {
      if (gameGeneration !== gameGenerationRef.current) return;
      setRewardError(getApiMessage(error, "Voucher belum bisa diklaim. Coba lagi sebentar ya."));
    },
  });

  const playSound = useCallback(
    (sound) => {
      if (mutedRef.current) return;
      const AudioContextClass = window.AudioContext || window.webkitAudioContext;
      if (!AudioContextClass) return;

      const context = audioContextRef.current || new AudioContextClass();
      audioContextRef.current = context;
      const notes = {
        click: [[440, 0.07]],
        match: [[660, 0.1], [880, 0.16]],
        win: [[523, 0.14], [659, 0.14], [784, 0.14], [1047, 0.32]],
        lose: [[392, 0.18], [330, 0.2], [262, 0.28]],
      };

      notes[sound].forEach(([frequency, duration], index) => {
        const startAt = context.currentTime + index * 0.12;
        const oscillator = context.createOscillator();
        const gain = context.createGain();
        oscillator.type = "sine";
        oscillator.frequency.setValueAtTime(frequency, startAt);
        gain.gain.setValueAtTime(0.0001, startAt);
        gain.gain.exponentialRampToValueAtTime(0.12, startAt + 0.015);
        gain.gain.exponentialRampToValueAtTime(0.0001, startAt + duration);
        oscillator.connect(gain);
        gain.connect(context.destination);
        oscillator.start(startAt);
        oscillator.stop(startAt + duration + 0.01);
      });
    },
    [],
  );

  const clearTimeouts = useCallback(() => {
    window.clearTimeout(mismatchTimeoutRef.current);
    window.clearTimeout(transitionTimeoutRef.current);
    window.clearTimeout(bonusTimeoutRef.current);
  }, []);

  const resetGameState = useCallback(() => {
    clearTimeouts();
    openCardsRef.current = [];
    matchedRef.current = [];
    lockRef.current = false;
    gameEndedRef.current = false;
    rewardRequestedRef.current = false;
    gameGenerationRef.current += 1;
    deadlineRef.current = 0;
    setRound(1);
    setDeck(buildMemoryDeck(1));
    setFlipped([]);
    setMatched([]);
    setTimeLeft(MEMORY_MATCH_ROUNDS[0].seconds);
    setRoundTransition(false);
    setGameWon(false);
    setGameOver(false);
    setBonusVisible(false);
    setReward(null);
    setRewardError("");
    resetReward();
  }, [clearTimeouts, resetReward]);

  const startGame = useCallback(() => {
    resetGameState();
    setStarted(true);
    playSound("click");
  }, [playSound, resetGameState]);

  const goHome = useCallback(() => {
    resetGameState();
    setStarted(false);
  }, [resetGameState]);

  const roundInfo = MEMORY_MATCH_ROUNDS[round - 1];
  useEffect(() => {
    if (!started || gameWon || gameOver || roundTransition) return undefined;

    deadlineRef.current = Date.now() + roundInfo.seconds * 1000;
    setTimeLeft(roundInfo.seconds);
    const timerId = window.setInterval(() => {
      const next = Math.max(0, Math.ceil((deadlineRef.current - Date.now()) / 1000));
      setTimeLeft(next);

      if (next === 0) {
        gameEndedRef.current = true;
        lockRef.current = true;
        window.clearInterval(timerId);
        window.clearTimeout(mismatchTimeoutRef.current);
        openCardsRef.current = [];
        setFlipped([]);
        setGameOver(true);
        playSound("lose");
      }
    }, 1000);

    return () => window.clearInterval(timerId);
  }, [gameOver, gameWon, playSound, roundInfo.seconds, roundTransition, round, started]);

  useEffect(() => {
    if (!gameWon || rewardRequestedRef.current) return;
    rewardRequestedRef.current = true;
    claimReward(gameGenerationRef.current);
  }, [claimReward, gameWon]);

  useEffect(
    () => () => {
      clearTimeouts();
      audioContextRef.current?.close();
    },
    [clearTimeouts],
  );

  const flipCard = (index) => {
    if (gameEndedRef.current || lockRef.current || matchedRef.current.includes(index)) return;
    if (openCardsRef.current.includes(index) || openCardsRef.current.length >= 2) return;

    playSound("click");
    const nextOpen = [...openCardsRef.current, index];
    openCardsRef.current = nextOpen;
    setFlipped(nextOpen);
    if (nextOpen.length < 2) return;

    lockRef.current = true;
    const [first, second] = nextOpen;

    if (deck[first].key === deck[second].key) {
      const nextMatched = [...matchedRef.current, first, second];
      matchedRef.current = nextMatched;
      setMatched(nextMatched);
      openCardsRef.current = [];
      setFlipped([]);
      playSound("match");
      deadlineRef.current += 5000;
      setTimeLeft(Math.ceil((deadlineRef.current - Date.now()) / 1000));
      setBonusVisible(true);
      window.clearTimeout(bonusTimeoutRef.current);
      bonusTimeoutRef.current = window.setTimeout(() => setBonusVisible(false), 1000);

      if (nextMatched.length === deck.length) {
        if (round === MEMORY_MATCH_ROUNDS.length) {
          gameEndedRef.current = true;
          setGameWon(true);
          playSound("win");
          return;
        }

        lockRef.current = true;
        setRoundTransition(true);
        transitionTimeoutRef.current = window.setTimeout(() => {
          if (gameEndedRef.current) return;
          const nextRound = round + 1;
          const nextRoundInfo = MEMORY_MATCH_ROUNDS[nextRound - 1];
          openCardsRef.current = [];
          matchedRef.current = [];
          lockRef.current = false;
          setRound(nextRound);
          setDeck(buildMemoryDeck(nextRound));
          setFlipped([]);
          setMatched([]);
          setTimeLeft(nextRoundInfo.seconds);
          deadlineRef.current = Date.now() + nextRoundInfo.seconds * 1000;
          setRoundTransition(false);
        }, 1100);
        return;
      }

      lockRef.current = false;
      return;
    }

    mismatchTimeoutRef.current = window.setTimeout(() => {
      openCardsRef.current = [];
      setFlipped([]);
      lockRef.current = false;
    }, 800);
  };

  const timeLabel = `00:${String(timeLeft).padStart(2, "0")}`;

  if (!started) {
    return <GameHome onStart={startGame} onExit={() => navigate("/profile")} />;
  }

  const boardWidth = `min(calc(100vw - 24px), calc(${(roundInfo.columns / roundInfo.rows) * 100}dvh - ${(roundInfo.columns / roundInfo.rows) * 80}px))`;

  return (
    <main className="fixed inset-0 z-[60] flex h-[100dvh] w-screen flex-col overflow-hidden bg-white">
      <style>{GAME_STYLE}</style>
      <header
        className="absolute z-10 grid grid-cols-[auto_1fr_auto] items-center"
        style={{
          top: "max(12px, env(safe-area-inset-top))",
          left: "max(12px, env(safe-area-inset-left))",
          right: "max(12px, env(safe-area-inset-right))",
        }}
      >
        <button
          type="button"
          onClick={goHome}
          aria-label="Kembali ke beranda game"
          className="flex h-10 w-10 items-center justify-center text-black transition hover:bg-neutral-100"
        >
          <Home size={19} />
        </button>
        <p
          aria-live="polite"
          className={`flex items-center justify-center gap-2 font-mono text-xs font-bold uppercase tabular-nums text-black sm:text-sm ${
            timeLeft < 10 ? "animate-pulse underline decoration-2 underline-offset-4" : ""
          }`}
        >
          <span>R{round}/3</span>
          <span aria-hidden="true" className="h-4 w-px bg-neutral-400" />
          <span>{timeLabel}</span>
          {bonusVisible ? <span className="animate-bounce">+5s!</span> : null}
        </p>
        <button
          type="button"
          onClick={() => {
            mutedRef.current = !mutedRef.current;
            setMuted(mutedRef.current);
          }}
          aria-label={muted ? "Aktifkan suara" : "Matikan suara"}
          className="flex h-10 w-10 items-center justify-center text-black transition hover:bg-neutral-100"
        >
          {muted ? <VolumeX size={19} /> : <Volume2 size={19} />}
        </button>
      </header>

      <div className="flex min-h-0 flex-1 items-center justify-center px-3 pb-2 pt-14">
        <div
          className="grid shrink-0 gap-[clamp(4px,1.3vmin,12px)]"
          style={{
            width: boardWidth,
            maxWidth: "calc(100vw - 24px)",
            maxHeight: "calc(100dvh - 80px)",
            aspectRatio: `${roundInfo.columns} / ${roundInfo.rows}`,
            gridTemplateColumns: `repeat(${roundInfo.columns}, minmax(0, 1fr))`,
            gridTemplateRows: `repeat(${roundInfo.rows}, minmax(0, 1fr))`,
          }}
        >
          {deck.map((card, index) => {
            const open = flipped.includes(index) || matched.includes(index);
            const done = matched.includes(index);
            const disabled = done || lockRef.current || gameEndedRef.current;
            return (
              <button
                key={card.id}
                type="button"
                onClick={() => flipCard(index)}
                aria-label={open ? card.label : `Kartu tertutup ${index + 1}`}
                aria-pressed={open}
                disabled={disabled}
                className={`group relative aspect-square min-h-0 min-w-0 [perspective:900px] ${
                  done ? "[animation:memory-match-bounce_500ms_ease]" : ""
                }`}
              >
                <span
                  className={`absolute inset-0 flex items-center justify-center transition-transform duration-500 [transform-style:preserve-3d] ${
                    open ? "[transform:rotateY(180deg)]" : ""
                  }`}
                >
                  <span
                    aria-hidden="true"
                    className={`absolute inset-0 flex items-center justify-center [backface-visibility:hidden] ${CARD_BACK}`}
                  >
                    <span className="font-mono text-3xl font-black">?</span>
                  </span>
                  <span
                    aria-hidden="true"
                    className="absolute inset-0 flex flex-col items-center justify-center gap-1 border-2 border-black bg-white text-black [transform:rotateY(180deg)] [backface-visibility:hidden]"
                  >
                    <span className="text-[clamp(1.5rem,5vmin,4.5rem)] leading-none">
                      {card.emoji}
                    </span>
                    <span className="font-mono text-[clamp(8px,1.4vmin,14px)]">
                      {card.label}
                    </span>
                    {done ? (
                      <span className="absolute right-1 top-1 text-black">
                        <Check size={16} />
                      </span>
                    ) : null}
                  </span>
                </span>
              </button>
            );
          })}
        </div>
      </div>

      {roundTransition && !gameOver ? (
        <div className="fixed inset-0 z-[70] flex flex-col items-center justify-center bg-white/95 p-5 text-center">
          <span className="text-5xl" aria-hidden="true">✦</span>
          <p className="mt-3 animate-bounce font-mono text-3xl font-black uppercase text-black">
            Ronde {round + 1}!
          </p>
        </div>
      ) : null}

      {gameOver ? (
        <div className="fixed inset-0 z-[70] flex flex-col items-center justify-center bg-white p-5 text-center">
          <div role="dialog" aria-modal="true" aria-labelledby="game-over-title" className="w-full max-w-md">
            <h2 id="game-over-title" className="font-mono text-2xl font-black uppercase text-black">
              Yah, waktu habis!
            </h2>
            <p className="mt-3 text-sm leading-6 text-neutral-600">
              Kamu sudah berusaha hebat. Yuk coba lagi dan selesaikan semua ronde!
            </p>
            <div className="mt-6 flex flex-wrap items-center justify-center gap-5">
              <button
                type="button"
                onClick={startGame}
                className="inline-flex min-h-11 items-center justify-center gap-2 border-2 border-black bg-white px-5 font-mono text-sm font-black uppercase text-black shadow-[4px_4px_0_#171717] transition hover:translate-x-0.5 hover:translate-y-0.5 hover:shadow-[2px_2px_0_#171717]"
              >
                <Play size={16} />
                Main ulang
              </button>
              <button
                type="button"
                onClick={goHome}
                className="inline-flex items-center gap-2 font-mono text-sm font-bold uppercase text-neutral-700 underline underline-offset-4"
              >
                <Home size={16} />
                Beranda
              </button>
            </div>
          </div>
        </div>
      ) : null}

      {gameWon ? (
        <div className="fixed inset-0 z-[70] flex items-center justify-center overflow-hidden bg-white p-4">
          <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden">
            {CONFETTI_PIECES.map((piece, index) => (
              <span
                key={index}
                className="absolute top-0 h-3 w-2"
                style={{
                  left: piece.left,
                  backgroundColor: piece.color,
                  borderRadius: piece.shape,
                  animation: `memory-confetti-fall ${2.4 + (index % 5) * 0.2}s ${piece.delay} ease-in infinite`,
                  "--drift": piece.drift,
                }}
              />
            ))}
          </div>
          <div role="dialog" aria-modal="true" aria-labelledby="game-won-title" className="relative z-10 w-full max-w-md text-center">
            <Trophy size={36} className="mx-auto" />
            <h2 id="game-won-title" className="mt-3 font-mono text-2xl font-black uppercase text-black">
              Hebat sekali, kamu berhasil!
            </h2>
            <p className="mt-2 text-sm leading-6 text-neutral-600">
              Semua kartu berhasil dicocokkan. Ini hadiah spesial untukmu!
            </p>

            {reward ? (
              <div className="mt-5">
                <p className="font-mono text-xs font-bold uppercase tracking-wide text-neutral-600">
                  Hadiah voucher
                </p>
                <p className="mt-1 font-semibold text-black">{reward.name}</p>
                <p className="mt-3 border-y border-black py-2 font-mono text-sm font-black text-black">
                  {voucherValue(reward)} · {reward.code}
                </p>
                <button
                  type="button"
                  onClick={() => navigate("/cart?tab=cart", { state: { voucherCode: reward.code } })}
                  className="mt-3 font-mono text-xs font-bold uppercase text-black underline underline-offset-4"
                >
                  Gunakan voucher saat belanja
                </button>
              </div>
            ) : isClaiming ? (
              <p role="status" className="mt-5 text-sm text-neutral-600">
                Mengambil voucher hadiah untukmu...
              </p>
            ) : rewardError ? (
              <div className="mt-5 text-sm text-neutral-700">
                <p>{rewardError}</p>
                <button
                  type="button"
                  onClick={() => {
                    rewardRequestedRef.current = true;
                    setRewardError("");
                    claimReward(gameGenerationRef.current);
                  }}
                  className="mt-2 font-mono text-xs font-black uppercase underline underline-offset-4"
                >
                  Coba klaim lagi
                </button>
              </div>
            ) : null}

            <button
              type="button"
              onClick={goHome}
              className="mt-6 inline-flex min-h-11 items-center justify-center gap-2 border-2 border-black bg-white px-5 font-mono text-sm font-black uppercase text-black shadow-[4px_4px_0_#171717] transition hover:translate-x-0.5 hover:translate-y-0.5 hover:shadow-[2px_2px_0_#171717]"
            >
              <Home size={16} />
              Beranda
            </button>
          </div>
        </div>
      ) : null}
    </main>
  );
}
