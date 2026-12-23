// A white label comes from Central, so a panel without a Central key carries our own brand.
export function showsCentralEntry(user, central) {
  return Boolean(user?.is_admin && central && !central.enabled && !central.entry_hidden);
}
