import { Link } from "@pageflow/react";
import { AdminLayout, useSetPageHeader } from "@pageflow/admin";
import { Badge } from "@ui/badge";
import { counterpartLabel, formatMoment, PARTY_LABELS } from "./format";
import type { ThreadRow, ThreadsProps } from "./types";

/**
 * "Messaging/Threads" — the reader's conversations, newest first.
 *
 * The list carries the counterpart, the party, the unread count and the time of
 * the last message. It carries NO message text: that is decided on the server,
 * and this page could not show what the server did not send. A thread opens on
 * its own page, where somebody asked for it.
 *
 * Mobile first: one column of rows at every width, so nothing scrolls sideways
 * on a counter tablet.
 */
export default function MessagingThreads({ state, message, base, unread_total, threads, page, pages, total }: ThreadsProps) {
  useSetPageHeader(
    {
      title: "Messagerie",
      description: "Vos conversations, la plus récente en premier.",
    },
    [],
  );

  return (
    <div className="space-y-6">
      <UnreadSummary count={unread_total} />

      {state !== "ok" && (
        <p role="alert" className="rounded-md border border-destructive/40 p-4 text-sm text-destructive">
          {message}
        </p>
      )}

      {state === "ok" && threads.length === 0 && (
        <p className="rounded-md border p-4 text-sm text-muted-foreground">Aucune conversation pour le moment.</p>
      )}

      {state === "ok" && threads.length > 0 && (
        <>
          <ul className="divide-y rounded-md border" aria-label="Conversations">
            {threads.map((row) => (
              <ThreadItem key={row.address} row={row} base={base} />
            ))}
          </ul>

          {pages !== undefined && pages > 1 && (
            <Pager base={base} page={page ?? 1} pages={pages} total={total ?? threads.length} />
          )}
        </>
      )}
    </div>
  );
}

function UnreadSummary({ count }: { count: number }) {
  return (
    <p className="text-sm text-muted-foreground">
      {count === 0 ? "Aucun message non lu." : `${count} message${count > 1 ? "s" : ""} non lu${count > 1 ? "s" : ""}.`}
    </p>
  );
}

function ThreadItem({ row, base }: { row: ThreadRow; base: string }) {
  const label = counterpartLabel(row);
  const kind = row.party === null ? "Adresse non reconnue" : PARTY_LABELS[row.party];

  return (
    <li>
      <Link
        href={`${base}/${encodeURIComponent(row.address)}`}
        className="flex items-center justify-between gap-3 px-4 py-3 hover:bg-muted/50"
      >
        <span className="min-w-0">
          <span className="block truncate font-medium">{label}</span>
          <span className="block text-xs text-muted-foreground">
            {kind} · {formatMoment(row.last_message_at)}
          </span>
        </span>
        {row.unread > 0 && (
          <Badge aria-label={`${row.unread} non lu${row.unread > 1 ? "s" : ""}`}>{row.unread}</Badge>
        )}
      </Link>
    </li>
  );
}

function Pager({ base, page, pages, total }: { base: string; page: number; pages: number; total: number }) {
  return (
    <nav aria-label="Pages" className="flex items-center justify-between text-sm">
      {page > 1 ? <Link href={`${base}?page=${page - 1}`} className="underline">Précédente</Link> : <span />}
      <span className="text-muted-foreground">
        Page {page} sur {pages} · {total} conversation{total > 1 ? "s" : ""}
      </span>
      {page < pages ? <Link href={`${base}?page=${page + 1}`} className="underline">Suivante</Link> : <span />}
    </nav>
  );
}
