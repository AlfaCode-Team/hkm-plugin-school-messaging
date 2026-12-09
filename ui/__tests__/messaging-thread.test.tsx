import { describe, it, expect, vi, beforeEach, afterEach } from "vitest";

// A reply reloads the page through Pageflow's router, which needs a live page to
// visit. The reload is asserted, not performed.
vi.mock("@pageflow/react", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@pageflow/react")>();

  return { ...actual, router: { ...actual.router, reload: vi.fn() } };
});
import type { ReactElement } from "react";
import { createElement } from "react";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { PageContext, router } from "@pageflow/react";
import { AdminLayout } from "@pageflow/admin";
import Page from "../admin/Pages/Messaging/Thread";
import fixture from "../__fixtures__/messaging-thread.json";
import unavailable from "../__fixtures__/messaging-thread-unavailable.json";
import type { ThreadProps } from "../shared/messaging/types";

/**
 * Component test for `Messaging/Thread`, rendered from the DUMPED fixtures.
 *
 * The probe message in the fixture is markup. The page must show it as the words
 * the person wrote, and must not create an element from it.
 */
function renderPage(file: { component: string; url: string; props: unknown }) {
  const props = file.props as ThreadProps;
  const child = createElement(Page as never, props as never);
  const layout = (Page as unknown as { layout?: (node: unknown) => ReactElement }).layout;
  const tree = typeof layout === "function" ? layout(child) : <AdminLayout>{child}</AdminLayout>;

  return render(<PageContext.Provider value={{ ...file, props } as never}>{tree}</PageContext.Provider>);
}

const PROBE = 'Bonjour <img src=x onerror="alert(1)"> — test d’échappement';

describe("Messaging/Thread", () => {
  let fetchMock: ReturnType<typeof vi.fn>;

  beforeEach(() => {
    fetchMock = vi.fn(async () => ({
      ok: true,
      status: 200,
      text: async () => "{}",
    }));
    vi.stubGlobal("fetch", fetchMock);
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it("shows the messages oldest first, each labelled as sent or received", () => {
    renderPage(fixture);

    const list = screen.getByRole("list", { name: "Messages" });
    const items = list.querySelectorAll(":scope > li");

    expect(items).toHaveLength((fixture.props as unknown as { messages: unknown[] }).messages.length);
    expect(items[0]).toHaveTextContent("Reçu");
    expect(items[1]).toHaveTextContent("Envoyé");
  });

  it("renders a message containing markup as its words, and creates no element from it", () => {
    const { container } = renderPage(fixture);

    expect(screen.getByText(PROBE)).toBeInTheDocument();
    expect(container.querySelector("img")).toBeNull();
    expect(container.querySelector("[onerror]")).toBeNull();
  });

  it("marks the thread read once, when it opens", async () => {
    renderPage(fixture);

    await waitFor(() => expect(fetchMock).toHaveBeenCalled());

    const [url, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit];
    expect(url).toBe("/api/messaging/conversations/T_12/read");
    expect(init.method).toBe("POST");
  });

  it("sends a reply to the peer as plain text on the JSON API", async () => {
    renderPage(fixture);

    fireEvent.change(screen.getByLabelText("Votre message"), { target: { value: "Bien reçu, merci." } });
    fireEvent.click(screen.getByRole("button", { name: "Envoyer" }));

    await waitFor(() => {
      expect(fetchMock.mock.calls.filter(([u]) => u === "/api/messaging/messages")).toHaveLength(1);
    });

    const send = fetchMock.mock.calls.find(([u]) => u === "/api/messaging/messages")!;
    expect((send[1] as RequestInit).method).toBe("POST");
    expect(JSON.parse((send[1] as RequestInit).body as string)).toEqual({ receiver: "T_12", text: "Bien reçu, merci." });

    await waitFor(() => expect(router.reload).toHaveBeenCalled());
  });

  it("does not offer a reply, and says why, when the directory is not bound", () => {
    renderPage(unavailable);

    expect(screen.getByRole("alert")).toHaveTextContent("school.people");
    expect(screen.queryByLabelText("Votre message")).toBeNull();
    expect(screen.queryByRole("list", { name: "Messages" })).toBeNull();
  });

  it("does not clear unread markers for a thread that did not open", () => {
    renderPage(unavailable);

    expect(fetchMock).not.toHaveBeenCalled();
  });
});
