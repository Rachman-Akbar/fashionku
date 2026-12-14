export const MEMORY_MATCH_ROUNDS = [
  { round: 1, pairCount: 3, seconds: 30, columns: 3, rows: 2 },
  { round: 2, pairCount: 6, seconds: 45, columns: 4, rows: 3 },
  { round: 3, pairCount: 8, seconds: 60, columns: 4, rows: 4 },
];

const PAIRS = [
  { key: "dress", emoji: "👗", label: "Gaun" },
  { key: "shoes", emoji: "👟", label: "Sepatu" },
  { key: "bag", emoji: "🎒", label: "Tas" },
  { key: "gift", emoji: "🎁", label: "Hadiah" },
  { key: "voucher", emoji: "🎟️", label: "Voucher" },
  { key: "delivery", emoji: "🚚", label: "Pengiriman" },
  { key: "favorite", emoji: "⭐", label: "Favorit" },
  { key: "shopping", emoji: "🛍️", label: "Belanja" },
];

export function buildMemoryDeck(roundNumber, random = Math.random) {
  const round = MEMORY_MATCH_ROUNDS[roundNumber - 1];
  if (!round) throw new RangeError(`Ronde tidak valid: ${roundNumber}`);

  const cards = PAIRS.slice(0, round.pairCount).flatMap((pair) => [
    { ...pair, id: `${roundNumber}-${pair.key}-a` },
    { ...pair, id: `${roundNumber}-${pair.key}-b` },
  ]);

  for (let index = cards.length - 1; index > 0; index -= 1) {
    const swap = Math.floor(random() * (index + 1));
    [cards[index], cards[swap]] = [cards[swap], cards[index]];
  }

  return cards;
}
