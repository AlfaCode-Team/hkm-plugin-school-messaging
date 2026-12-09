import { describe, it, expect } from "vitest";
import type { ReactElement } from "react";
import { createElement } from "react";
import { render, screen, within } from "@testing-library/react";
import { PageContext } from "@pageflow/react";
import { AdminLayout } from "@pageflow/admin";
import Page from "../admin/Pages/Messaging/Threads";
import fixture from "../__fixtures__/messaging-threads.json";
import threadFixture from "../__fixtures__/messaging-thread.json";
import type { ThreadsProps } from "../shared/messaging/types";

/**
 * Component test for `Messaging/Threads`, rendered from the DUMPED fixture.
 *
 * The fixture was written by running the real service (tools/dump-ui-fixtures.php),
 * so a renamed prop fails here rather than shipping a page that reads nothing.
 */
function renderPage(file: { component: string; url: string; props: unknown }) {
  const props = file.props as ThreadsProps;
  const child = createElement(Page as never, props as never);
  const layout = (Page as unknown as { layout?: (node: unknown) => ReactElement }).layout;
  const tree = typeof layout === "function" ? layout(child) : <AdminLayout>{child}</AdminLayout>;

  return render(<PageContext.Provider value={{ ...file, props } as never}>{tree}</PageContext.Provider>);
}

const props = fixture.props as unknown as ThreadsProps;

/** Words from the thread's own messages. None of them may appear on the list. */
const messageTexts = (threadFixture.props as unknown as { messages: { text: string }[] }).messages.map((m) => m.text);

describe("Messaging/Threads", () => {
  it("lists each conversation by the name the directory gave, with its party", () => {
    renderPage(fixture);

    const list = screen.getByRole("list", { name: "Conversations" });
    const items = within(list).getAllByRole("listitem");

    expect(items).toHaveLength(props.threads.length);
    expect(within(list).getByText("M. Teacher")).toBeInTheDocument();
    expect(within(list).getByText(/Enseignant · 11\/11\/2026 09:00/)).toBeInTheDocument();
  });

  it("shows the unread count beside each conversation that has one, and a summary of the total", () => {
    renderPage(fixture);

    const teacherRow = props.threads.find((t) => t.address === "T_12")!;
    expect(screen.getByLabelText(`${teacherRow.unread} non lus`)).toBeInTheDocument();
    expect(screen.getByText(`${props.unread_total} messages non lus.`)).toBeInTheDocument();
  });

  it("opens each conversation on its own thread page, by its address", () => {
    renderPage(fixture);

    const hrefs = screen.getAllByRole("link").map((a) => a.getAttribute("href"));

    for (const row of props.threads) {
      expect(hrefs).toContain(`/messaging/inbox/${encodeURIComponent(row.address)}`);
    }
  });

  it("carries no message text: the list never shows a word of a conversation", () => {
    const { container } = renderPage(fixture);

    for (const text of messageTexts) {
      expect(container.textContent).not.toContain(text);
    }
    expect(container.textContent).not.toContain("<img");
  });

  it("names the party and the address, and never guesses a name, when the directory gave none", () => {
    const unnamed: ThreadsProps = {
      ...props,
      threads: [{ address: "C_44", party: "comptable", name: null, unread: 0, last_message_at: "2026-11-10 08:45:00" }],
    };

    renderPage({ component: fixture.component, url: fixture.url, props: unnamed });

    expect(screen.getByText("Comptabilité · C_44")).toBeInTheDocument();
  });

  it("says so when there is no conversation yet", () => {
    renderPage({ component: fixture.component, url: fixture.url, props: { ...props, threads: [], unread_total: 0 } });

    expect(screen.getByText("Aucune conversation pour le moment.")).toBeInTheDocument();
    expect(screen.getByText("Aucun message non lu.")).toBeInTheDocument();
  });

  it("shows the refusal in words and no list when the server refuses the read", () => {
    renderPage({
      component: fixture.component,
      url: fixture.url,
      props: { state: "refused", message: "Accès refusé.", base: "/messaging/inbox", unread_total: 0, threads: [] },
    });

    expect(screen.getByRole("alert")).toHaveTextContent("Accès refusé.");
    expect(screen.queryByRole("list", { name: "Conversations" })).toBeNull();
  });
});
