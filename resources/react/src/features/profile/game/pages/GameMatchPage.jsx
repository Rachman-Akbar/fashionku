import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useMutation, useQueryClient } from "@tanstack/react-query";
import { useNavigate } from "react-router-dom";
import { Gift, Sparkles, TicketPercent, Truck } from "lucide-react";
import { profileLayout } from "@/features/profile/components/profileLayoutClasses";
import { claimGameReward, voucherKeys } from "@/features/order/voucher/services/voucherService";
import { getApiMessage } from "@/core/utils/apiClient";
import { formatPrice } from "@/shared/utils/utils";

const PAIRS = [
  { key: "gift", icon: Gift, label: "Hadiah" },
  { key: "ticket", icon: TicketPercent, label: "Voucher" },
  { key: "truck", icon: Truck, label: "Gratis ongkir" },
  { key: "sparkles", icon: Sparkles, label: "Diskon" },
];

function shuffle(cards) {
  const next = [...cards];
  for (let index = next.length - 1; index > 0; index -= 1) {
    const swap = Math.floor(Math.random() * (index + 1));
    [next[index], next[swap]] = [next[swap], next[index]];
  }
  return next;
}

function buildDeck() {
  return shuffle(PAIRS.flatMap((pair) => [pair, pair]).map((pair, index) => ({ ...pair, id: `${pair.key}-${index}` })));
}

function voucherValue(voucher) {
  if (!voucher) return "";
  if (voucher.discountTarget === "shipping" && voucher.discountType === "percentage" && Number(voucher.discountValue) >= 100) {
    return "Gratis ongkir";
  }
  return voucher.discountType === "percentage"
    ? `${voucher.discountValue}%`
    : formatPrice(voucher.discountValue);
}

export default function GameMatchPage() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [deck, setDeck] = useState(buildDeck);
  const [flipped, setFlipped] = useState([]);
  const [matched, setMatched] = useState([]);
  const [moves, setMoves] = useState(0);
  const [reward, setReward] = useState(null);
  const [message, setMessage] = useState("");
  const lockRef = useRef(false);
  const rewardRequested = useRef(false);

  const rewardMutation = useMutation({
    mutationFn: claimGameReward,
    onSuccess: (claimed) => {
      setReward(claimed);
      setMessage("Kartu cocok semua! Hadiah Game Match berhasil diklaim.");
      queryClient.invalidateQueries({ queryKey: voucherKeys.mine() });
    },
    onError: (error) => {
      setMessage(getApiMessage(error, "Hadiah belum bisa diklaim."));
    },
  });

  const completed = deck.length > 0 && matched.length === deck.length;

  useEffect(() => {
    if (!completed || rewardRequested.current) return;
    rewardRequested.current = true;
    rewardMutation.mutate();
  }, [completed, rewardMutation]);

  const flip = useCallback(
    (index) => {
      if (lockRef.current || flipped.includes(index) || matched.includes(index)) return;

      const next = [...flipped, index];
      setFlipped(next);

      if (next.length < 2) return;

      const [first, second] = next;
      setMoves((current) => current + 1);

      if (deck[first].key === deck[second].key) {
        setMatched((current) => [...current, first, second]);
        setFlipped([]);
        return;
      }

      lockRef.current = true;
      window.setTimeout(() => {
        setFlipped([]);
        lockRef.current = false;
      }, 700);
    },
    [deck, flipped, matched],
  );

  const restart = () => {
    lockRef.current = false;
    rewardRequested.current = false;
    setDeck(buildDeck());
    setFlipped([]);
    setMatched([]);
    setMoves(0);
    setReward(null);
    setMessage("");
    rewardMutation.reset();
  };

  const useReward = () => {
    if (!reward?.code) return;
    navigate("/cart?tab=cart", { state: { voucherCode: reward.code } });
  };

  const progress = useMemo(
    () => (deck.length ? Math.round((matched.length / deck.length) * 100) : 0),
    [deck.length, matched.length],
  );

  return (
    <section className={profileLayout.contentShell}>
      <div className={profileLayout.contentInner}>
        <div className={profileLayout.contentHeader}>
          <div>
            <span className={profileLayout.contentEyebrow}>Game Match</span>
            <h2 className={profileLayout.contentTitle}>Cocokkan kartu, raih hadiah</h2>
            <p className={`mt-2 ${profileLayout.contentDesc}`}>
              Buka dua kartu yang sama. Selesaikan semua pasangan untuk mendapatkan voucher diskon
              atau hadiah menarik lainnya. Hadiah diklaim otomatis satu kali per hari.
            </p>
          </div>
          {completed ? (
            <button type="button" onClick={restart} className={profileLayout.secondaryButton}>
              Main lagi
            </button>
          ) : null}
        </div>

        <hr className={profileLayout.divider} />

        <div className="flex flex-wrap items-center justify-between gap-3 py-4">
          <div className="flex items-center gap-2 text-sm font-semibold text-slate-600">
            <span className="rounded-full bg-[var(--color-primary-soft-strong)] px-3 py-1 text-[var(--color-primary)]">
              {matched.length / 2} / {deck.length / 2} pasangan
            </span>
            <span className="text-slate-400">{moves} langkah</span>
          </div>
          <div className="h-2 w-40 overflow-hidden rounded-full bg-slate-100">
            <div
              className="h-full rounded-full bg-[var(--color-primary)] transition-all"
              style={{ width: `${progress}%` }}
            />
          </div>
        </div>

        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
          {deck.map((card, index) => {
            const Icon = card.icon;
            const open = flipped.includes(index) || matched.includes(index);
            const done = matched.includes(index);
            return (
              <button
                key={card.id}
                type="button"
                onClick={() => flip(index)}
                aria-label={open ? card.label : "Kartu tertutup"}
                className={`group relative flex aspect-[4/3] items-center justify-center rounded-2xl border transition ${
                  done
                    ? "border-[var(--color-primary)] bg-[var(--color-primary-soft-strong)] text-[var(--color-primary)]"
                    : open
                      ? "border-slate-200 bg-white text-slate-700 shadow-sm"
                      : "border-transparent bg-[var(--color-primary)] text-white hover:-translate-y-0.5 hover:shadow-lg"
                }`}
              >
                {open ? (
                  <span className="flex flex-col items-center gap-2">
                    <Icon size={28} />
                    <span className="text-xs font-semibold">{card.label}</span>
                  </span>
                ) : (
                  <Sparkles size={24} className="opacity-60 transition group-hover:opacity-100" />
                )}
              </button>
            );
          })}
        </div>

        {message ? (
          <p
            className={`mt-5 rounded-xl px-4 py-3 text-sm font-semibold ${
              reward ? "bg-emerald-50 text-emerald-700" : "bg-amber-50 text-amber-700"
            }`}
          >
            {message}
          </p>
        ) : null}

        {reward ? (
          <div className="mt-6 overflow-hidden rounded-2xl border border-[var(--color-primary)] bg-white shadow-sm">
            <div className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
              <div className="flex items-start gap-3">
                <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-[var(--color-primary-soft-strong)] text-[var(--color-primary)]">
                  <TicketPercent size={24} />
                </span>
                <div>
                  <p className="text-xs font-semibold uppercase tracking-wide text-slate-400">
                    Voucher hadiah Anda
                  </p>
                  <h3 className="text-lg font-semibold text-slate-950">{reward.name}</h3>
                  <p className="mt-1 text-sm text-slate-600">
                    {voucherValue(reward)} · Kode <b className="uppercase">{reward.code}</b>
                  </p>
                </div>
              </div>
              <button type="button" onClick={useReward} className={profileLayout.primaryButton}>
                Pakai voucher
              </button>
            </div>
          </div>
        ) : null}

        {!reward && rewardMutation.isError ? (
          <button type="button" onClick={restart} className={`mt-4 ${profileLayout.secondaryButton}`}>
            Main ulang
          </button>
        ) : null}
      </div>
    </section>
  );
}
