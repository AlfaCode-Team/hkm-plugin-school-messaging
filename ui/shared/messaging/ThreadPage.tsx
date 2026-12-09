import { useEffect, useState } from "react";
import type { FormEvent } from "react";
import { Link, router } from "@pageflow/react";
import { useSetPageHeader } from "@pageflow/admin";
import { Button } from "@ui/button";
import { Label } from "@ui/label";
import { Textarea } from "@ui/textarea";
import { formatMoment } from "./format";
import { messagingApi, MessagingApiError } from "./api";
import type { ThreadMessage, ThreadProps } from "./types";

/** The most a message may hold. The server refuses a longer one with the same count. */
const MAX_LENGTH = 4000;

/**
 * "Messaging/Thread" — one conversation, oldest message first.
 *
 * Every message is rendered as TEXT. The legacy put message text into `innerHTML`
 * (`messaging/message_phone.php:305`), so a message containing markup ran as
 * markup. Nothing here is set as HTML, so the same text shows as written.
 *
 * Opening the thread clears its unread markers, once, from the page. A failure to
 * clear them does not hide the messages: the count is a convenience, the thread is
 * the record.
 */
export default function MessagingThread({ state, message, base, peer, messages }: ThreadProps) {
  useSetPageHeader(
    {
      title: "Conversation",
      description: peer !== undefined ? peer : undefined,
    },
    [peer],
  );

  useEffect(() => {
    if (state !== "ok" || peer === undefined) {
      return;
    }

    messagingApi.markRead(peer).catch(() => {
      // Silent on purpose: see the note above.
    });
  }, [state, peer]);

  return (
    <div className="space-y-6">
      <p>
        <Link href={base} className="text-sm underline">
          ← Retour aux conversations
        </Link>
      </p>

      {state !== "ok" && (
        <p role="alert" className="rounded-md border border-destructive/40 p-4 text-sm text-destructive">
          {message}
        </p>
      )}

      {state === "ok" && messages !== undefined && (
        <>
          {messages.length === 0 ? (
            <p className="rounded-md border p-4 text-sm text-muted-foreground">Aucun message dans cette conversation.</p>
          ) : (
            <ol className="space-y-3" aria-label="Messages">
              {messages.map((m) => (
                <MessageBubble key={m.id} message={m} />
              ))}
            </ol>
          )}

          {peer !== undefined && <ReplyForm peer={peer} />}
        </>
      )}
    </div>
  );
}

function MessageBubble({ message }: { message: ThreadMessage }) {
  const sent = message.type === "sent";

  return (
    <li className={`max-w-[85%] rounded-md border p-3 text-sm ${sent ? "ml-auto bg-muted" : "mr-auto"}`}>
      <p className="whitespace-pre-wrap break-words">{message.text}</p>
      <time dateTime={message.sent_at} className="mt-1 block text-xs text-muted-foreground">
        {sent ? "Envoyé" : "Reçu"} · {formatMoment(message.sent_at)}
      </time>
    </li>
  );
}

function ReplyForm({ peer }: { peer: string }) {
  const [text, setText] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const body = text.trim();

    if (body === "") {
      return;
    }

    setBusy(true);
    setError(null);

    try {
      await messagingApi.send(peer, body);
      setText("");
      // A write does not remount the page (router.post keeps its state), so the new
      // message is fetched explicitly.
      router.reload();
    } catch (e) {
      setError(e instanceof MessagingApiError ? e.message : "Le message n’a pas pu être envoyé.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={onSubmit} className="space-y-2" aria-label="Répondre">
      <Label htmlFor="reply-text">Votre message</Label>
      <Textarea
        id="reply-text"
        value={text}
        onChange={(e) => setText(e.target.value)}
        maxLength={MAX_LENGTH}
        rows={3}
      />
      <div className="flex items-center justify-between gap-3">
        <span className="text-xs text-muted-foreground">
          {text.length} / {MAX_LENGTH}
        </span>
        <Button type="submit" disabled={busy || text.trim() === ""}>
          Envoyer
        </Button>
      </div>
      {error !== null && (
        <p role="alert" className="text-sm text-destructive">
          {error}
        </p>
      )}
    </form>
  );
}
