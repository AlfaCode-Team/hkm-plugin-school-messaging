// Mirrors the page props built by `Infrastructure/Http/Pages/MessagingPageProps.php`
// and the JSON of `GET /api/messaging/threads` (ThreadListView).

/** Who the counterpart is, as the address prefix says. Null for an address that does not parse. */
export type Party = "admin" | "teacher" | "family" | "comptable";

export type PageState = "ok" | "unavailable" | "refused";

export interface ThreadRow {
  address: string;
  party: Party | null;
  /** From the directory when the project has bound one; null otherwise. Never guessed. */
  name: string | null;
  unread: number;
  /** `Y-m-d H:i:s` in the school's clock, as the server wrote it. */
  last_message_at: string;
}

export interface ThreadsProps {
  state: PageState;
  message?: string;
  base: string;
  unread_total: number;
  threads: ThreadRow[];
  page?: number;
  per_page?: number;
  total?: number;
  pages?: number;
}

export interface ThreadMessage {
  id: number;
  /** "sent" when the reader wrote it, "received" otherwise. */
  type: "sent" | "received";
  /** The message as the person wrote it. Plain text: it is rendered escaped, never as markup. */
  text: string;
  sent_at: string;
}

export interface ThreadProps {
  state: PageState;
  message?: string;
  base: string;
  peer?: string;
  messages?: ThreadMessage[];
}
