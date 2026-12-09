// Thin client for the messaging JSON API (`/api/messaging/…`).
//
// `fetch`, not `router.*`: these are plain JSON endpoints, and a Pageflow visit
// would parse their envelope as page props. Opening a thread and reading the
// list are first paints; everything the reader does afterwards comes through here.
import { csrfHeaderName, csrfToken } from "@pageflow/react";

export class MessagingApiError extends Error {
  readonly status: number;

  constructor(status: number, message: string) {
    super(message);
    this.name = "MessagingApiError";
    this.status = status;
  }
}

async function send(path: string, method: "POST", body?: unknown): Promise<unknown> {
  const headers: Record<string, string> = { Accept: "application/json" };

  if (body !== undefined) {
    headers["Content-Type"] = "application/json";
  }

  const token = csrfToken();
  if (token !== null) {
    headers[csrfHeaderName()] = token;
  }

  const response = await fetch(path, {
    method,
    headers,
    credentials: "same-origin",
    body: body === undefined ? undefined : JSON.stringify(body),
  });

  const text = await response.text();
  let payload: unknown = null;

  try {
    payload = text === "" ? null : JSON.parse(text);
  } catch {
    // An HTML page from the edge, not from this application. The status is the useful part.
    payload = null;
  }

  if (!response.ok) {
    const envelope = payload as { error?: { message?: string } } | null;
    throw new MessagingApiError(response.status, envelope?.error?.message ?? `Requête refusée (${response.status}).`);
  }

  return payload;
}

export const messagingApi = {
  /** POST /api/messaging/messages — the reader writes to a reachable address. */
  async send(receiver: string, text: string): Promise<void> {
    await send("/api/messaging/messages", "POST", { receiver, text });
  },

  /** POST /api/messaging/conversations/{peer}/read — clears the markers addressed to the reader. */
  async markRead(peer: string): Promise<void> {
    await send(`/api/messaging/conversations/${encodeURIComponent(peer)}/read`, "POST");
  },
};
