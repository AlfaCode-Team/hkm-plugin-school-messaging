import type { Party } from "./types";

/** The party as the person at the screen knows it. */
export const PARTY_LABELS: Record<Party, string> = {
  admin: "Direction",
  teacher: "Enseignant",
  family: "Famille",
  comptable: "Comptabilité",
};

/** Name when the directory gave one; otherwise the party and the address, never a guessed name. */
export function counterpartLabel(row: { name: string | null; party: Party | null; address: string }): string {
  if (row.name !== null && row.name !== "") {
    return row.name;
  }

  const party = row.party === null ? "Adresse non reconnue" : PARTY_LABELS[row.party];

  return `${party} · ${row.address}`;
}

/**
 * `YYYY-MM-DD HH:MM:SS` → `DD/MM/YYYY HH:MM`. Read from the string, not through
 * `Date`: the server wrote the school's clock, and a browser in another zone
 * would shift it.
 */
export function formatMoment(value: string): string {
  if (!/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/.test(value)) {
    return value;
  }

  return `${value.slice(8, 10)}/${value.slice(5, 7)}/${value.slice(0, 4)} ${value.slice(11, 16)}`;
}
