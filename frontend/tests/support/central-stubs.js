import { createTranslator } from "use-intl";

// What the page reads on the server; each test sets globalThis.__central.
const now = () => globalThis.__central;

export const getTranslations = async (namespace) => createTranslator({ locale: now().locale, messages: now().messages, namespace });
export const getCurrentUser = async () => now().user;
export const getCentralStatus = async () => now().status;
export const getServerFacts = async () => now().facts;
export const getBranding = async () => ({ name: "Acme" });
export const setCentralEntryHidden = (hidden) => now().save(hidden);
export const PageCrumb = () => null;

export function notFound() {
  throw new Error("not found");
}
export function redirect(path) {
  throw new Error(`redirect ${path}`);
}
