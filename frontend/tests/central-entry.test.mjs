import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { afterEach, before, beforeEach, describe, test } from "node:test";
import { locales } from "../i18n/routing.js";
import { showsCentralEntry } from "../lib/central/entry.js";
import { centralStatusResponseSchema } from "../lib/schemas/central.js";
import { installDom, loadComponent } from "./support/dom.mjs";

installDom();
const { createElement } = await import("react");
const { IntlProvider } = await import("use-intl");
const { cleanup, fireEvent, render, screen, waitFor, within } = await import("@testing-library/react");

const messagesFor = (locale) => JSON.parse(readFileSync(`messages/${locale}.json`, "utf8"));
const en = messagesFor("en");
const intl = (child, locale = "en") =>
  createElement(IntlProvider, { locale, messages: messagesFor(locale), timeZone: "UTC" }, child);

const off = { enabled: false, token: null, connected: false, last_used_at: null, entry_hidden: false };

afterEach(() => {
  cleanup();
  window.history.replaceState(null, "", "/");
  document.cookie = "sidebar_state=; path=/; max-age=0";
});

test("only administrators of a panel without a Central key see the entry", () => {
  const admin = { is_admin: true };
  assert.equal(showsCentralEntry(admin, off), true);
  assert.equal(showsCentralEntry({ is_admin: false }, off), false, "a customer of the agency gets no advertising");
  assert.equal(showsCentralEntry(null, off), false);
  // A white label comes from Central, so a key also means: possibly not our brand.
  assert.equal(showsCentralEntry(admin, { ...off, enabled: true }), false);
  assert.equal(showsCentralEntry(admin, { ...off, enabled: true, connected: true }), false);
  assert.equal(showsCentralEntry(admin, { ...off, entry_hidden: true }), false);
  assert.equal(showsCentralEntry(admin, undefined), false, "an unknown state shows nothing");
});

test("a panel that doesn't know the setting yet counts as not hidden", () => {
  assert.equal(centralStatusResponseSchema.parse({ central: { enabled: false } }).central.entry_hidden, false);
});

describe("the entry in the sidebar", () => {
  let AppLayout;

  before(async () => {
    const shell = "tests/support/shell-stubs.js";
    const navigation = "tests/support/navigation-stubs.js";
    ({ default: AppLayout } = await loadComponent("app/(app)/layout.jsx", {
      "next/navigation": navigation,
      "next/link": navigation,
      "lucide-react/dynamic": navigation,
      "next/headers": shell,
      "@/components/ui/app-link": "tests/support/app-link-stub.jsx",
      "@/lib/i18n/server-locale": "tests/support/ssr-stubs.js",
      "@/lib/auth/signed-out-path": "tests/support/ssr-stubs.js",
      "@/lib/api/retry": shell,
      "@/lib/server/get-reboot-required": shell,
      "@/hooks/use-branding": shell,
      "@/hooks/use-server-identity": shell,
      "@/components/sections/server-restart-overlay": shell,
      "@/components/applications/reload-pending-provider": shell,
      "@/components/sections/app-header": shell,
      "@/components/ui/sidebar": "tests/support/sidebar-stubs.js",
    }));
  });

  async function shell(t, { admin = true, central = off, status = 200, width = 1280 } = {}) {
    const media = window.matchMedia;
    t.mock.method(window, "matchMedia", (query) => ({ ...media(query), matches: query === "(max-width: 767px)" && width < 768 }));
    t.mock.method(console, "error", () => {});
    const asked = [];
    t.mock.method(globalThis, "fetch", async (url) => {
      const path = new URL(url, "http://panel.test").pathname.replace(/^.*\/api/, "");
      asked.push(path);
      if (path === "/auth/me") return Response.json({ user: { id: 1, username: "alex", is_admin: admin } });
      if (path === "/central/status") return Response.json({ central }, { status });
      return Response.json({ permissions: [{ name: "dashboard", level: "server", url: "/dashboard", title: "Dashboard", icon: "folder", permissions: { view: true } }] });
    });
    const layout = await AppLayout({ children: null });
    const view = render(intl(layout));
    if (width < 768) await waitFor(() => assert.equal(screen.queryByRole("navigation") === null, true));
    return { ...view, asked };
  }
  // Compared as booleans: printing a page element for a failed assertion takes gigabytes.
  const entry = (scope = screen) => scope.queryByRole("link", { name: /^Central/ });

  test("an administrator finds it at the bottom, marked as coming", async (t) => {
    const { asked } = await shell(t);
    const link = entry();
    assert.equal(link.getAttribute("href"), "/central");
    assert.equal(link.getAttribute("aria-current"), null);
    assert.ok(within(link).getByText(en.common.soon));
    assert.ok(within(link).getByText(en.centralPage.entry.hint));
    assert.equal(asked.filter((path) => path === "/central/status").length, 1);
  });

  test("it marks the open page", async (t) => {
    window.history.replaceState(null, "", "/central");
    await shell(t);
    assert.equal(entry().getAttribute("aria-current"), "page");
  });

  test("nobody else sees it, and Central's state is not even asked for", async (t) => {
    const { asked } = await shell(t, { admin: false });
    assert.equal(entry() === null, true);
    assert.ok(!asked.includes("/central/status"));
  });

  for (const [why, options] of [
    ["connected to Central", { central: { ...off, enabled: true, token: "sv_central_a***" } }],
    ["hidden by an administrator", { central: { ...off, entry_hidden: true } }],
    ["a state that could not be read", { status: 500 }],
  ]) {
    test(`it is not there: ${why}`, async (t) => {
      await shell(t, options);
      assert.equal(entry() === null, true);
      assert.ok(screen.getByRole("link", { name: "Dashboard" }), "the rest of the menu is");
    });
  }

  test("a collapsed sidebar keeps the icon, with a name", async (t) => {
    document.cookie = "sidebar_state=false; path=/";
    await shell(t);
    const link = screen.getByRole("link", { name: "Central" });
    assert.equal(link.textContent, "");
    assert.ok(link.querySelector("svg"));
  });

  test("on a phone it closes the menu it was opened from", async (t) => {
    const view = await shell(t, { width: 390 });
    fireEvent.click(view.container.querySelector('[data-sidebar="trigger"]'));
    const link = entry(within(screen.getByRole("dialog")));
    link.addEventListener("click", (event) => event.preventDefault());
    fireEvent.click(link);
    await waitFor(() => assert.equal(screen.queryByRole("dialog") === null, true));
  });
});

describe("the page", () => {
  let CentralPage, CentralOverview;

  before(async () => {
    const stub = "tests/support/central-stubs.js";
    const stubs = {
      "next/navigation": stub,
      "next-intl/server": stub,
      sonner: "tests/support/sonner-stub.js",
      "@/lib/auth/get-current-user": stub,
      "@/lib/admin/get-central": stub,
      "@/lib/server/get-server-facts": stub,
      "@/lib/branding/get-branding": stub,
      "@/lib/api/central": stub,
      "@/components/sections/page-crumb": stub,
      "@/hooks/use-refresh": "tests/support/use-refresh-stub.js",
    };
    ({ default: CentralPage } = await loadComponent("app/(app)/central/page.jsx", stubs));
    ({ CentralOverview } = await loadComponent("components/central/central-overview.jsx", stubs));
  });

  beforeEach(() => {
    globalThis.__toasts = [];
    globalThis.__refreshes = 0;
    globalThis.__central = {
      locale: "en",
      messages: en,
      user: { is_admin: true },
      status: { data: { central: off } },
      facts: { hostname: "web-01" },
      save: async () => ({}),
    };
  });

  test("is for administrators only", async () => {
    for (const user of [null, { is_admin: false }]) {
      globalThis.__central.user = user;
      await assert.rejects(CentralPage(), /not found/);
    }
  });

  test("a connected panel goes to its connection instead", async () => {
    globalThis.__central.status = { data: { central: { ...off, enabled: true } } };
    await assert.rejects(CentralPage(), /redirect \/admin\/central/);
  });

  test("opens by its address when the entry is hidden, and when the state is unknown", async () => {
    const hidden = async () => (await CentralPage()).props.children.at(-1).props;
    assert.deepEqual(await hidden(), { hostname: "web-01", hidden: false });
    globalThis.__central.status = { data: { central: { ...off, entry_hidden: true } } };
    assert.equal((await hidden()).hidden, true);
    Object.assign(globalThis.__central, { status: { data: null, failed: true }, facts: null });
    assert.deepEqual(await hidden(), { hostname: undefined, hidden: false });
  });

  for (const locale of locales) {
    test(`says everything in ${locale}, under the panel's own brand`, async () => {
      const messages = messagesFor(locale);
      Object.assign(globalThis.__central, { locale, messages });
      const page = messages.centralPage;
      const { container } = render(intl(await CentralOverview({ hostname: "web-01", hidden: false }), locale));
      const text = container.textContent;

      assert.equal(screen.getAllByRole("heading", { level: 1 }).length, 1);
      assert.deepEqual(
        screen.getAllByRole("heading", { level: 2 }).map((h) => h.textContent),
        [page.benefits.title, page.addons.title, page.compare.title],
      );
      assert.equal(screen.getAllByRole("heading", { level: 3 }).length, 13);
      for (const group of [page.benefits, page.addons]) {
        for (const item of Object.values(group).filter((value) => typeof value === "object")) {
          assert.ok(text.includes(item.title) && text.includes(item.text), `${locale}: ${item.title}`);
        }
      }
      assert.equal(screen.getAllByRole("rowheader").length, 8);
      assert.ok(text.includes("Acme Central"), "the brand is the panel's");
      assert.doesNotMatch(text, /ServerAvatar|[{}]|centralPage\./);
      assert.doesNotMatch(text, /[$€₹]\s?\d|\d\s?[$€₹]/, "no prices before there are any");
    });
  }

  test("a long server name is shortened, never the words that say it is this one", async () => {
    const hostname = "ubuntu-s-1vcpu-1gb-fra1-01";
    render(intl(await CentralOverview({ hostname, hidden: false })));
    const name = screen.getByText(hostname);
    assert.equal(name.classList.contains("truncate"), true);
    assert.equal(name.parentElement.textContent, `${hostname} · this server`);
    assert.equal(name.parentElement.classList.contains("truncate"), false);
  });

  test("the comparison is readable without its icons", async () => {
    render(intl(await CentralOverview({ hostname: "web-01", hidden: false })));
    const row = screen.getByRole("row", { name: new RegExp(en.centralPage.compare.alerts.label) });
    assert.deepEqual(within(row).getAllByRole("cell").map((cell) => cell.textContent), ["No", "Yes"]);
  });

  async function press(hidden, save) {
    globalThis.__central.save = save;
    render(intl(await CentralOverview({ hostname: "web-01", hidden })));
    const { hide, show } = en.centralPage;
    fireEvent.click(screen.getByRole("button", { name: hidden ? show : hide }));
    await waitFor(() => assert.equal(globalThis.__toasts.length, 1));
    return globalThis.__toasts[0];
  }

  test("an administrator can hide the entry and bring it back", async (t) => {
    const save = t.mock.fn(async () => ({}));
    assert.deepEqual(await press(false, save), { kind: "success", message: en.centralPage.hidden });
    cleanup();
    globalThis.__toasts = [];
    assert.deepEqual(await press(true, save), { kind: "success", message: en.centralPage.shown });
    assert.deepEqual(save.mock.calls.map((call) => call.arguments[0]), [true, false]);
    assert.equal(globalThis.__refreshes, 2, "the sidebar follows without a reload");
  });

  test("a failure says so and leaves the button usable", async () => {
    const toast = await press(false, async () => {
      throw new Error("network");
    });
    assert.equal(toast.kind, "error");
    assert.equal(globalThis.__refreshes, 0);
    await waitFor(() => assert.equal(screen.getByRole("button", { name: en.centralPage.hide }).disabled, false));
  });
});
