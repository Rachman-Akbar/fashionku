import { describe, expect, it } from "vitest";
import { buildMemoryDeck, MEMORY_MATCH_ROUNDS } from "./memoryMatch";

describe("memory match rounds", () => {
  it("builds the configured number of matching pairs in each round", () => {
    MEMORY_MATCH_ROUNDS.forEach(({ round, pairCount }) => {
      const deck = buildMemoryDeck(round);
      const counts = deck.reduce((result, card) => {
        result[card.key] = (result[card.key] || 0) + 1;
        return result;
      }, {});

      expect(deck).toHaveLength(pairCount * 2);
      expect(Object.values(counts)).toEqual(Array(pairCount).fill(2));
      expect(new Set(deck.map((card) => card.id)).size).toBe(pairCount * 2);
    });
  });

  it("rejects round numbers outside the configured game", () => {
    expect(() => buildMemoryDeck(0)).toThrow(RangeError);
    expect(() => buildMemoryDeck(4)).toThrow(RangeError);
  });
});
