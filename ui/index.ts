// Public barrel for the school-messaging UI — reachable from any surface as
// `@school-messaging` once `hkm ui sync` has federated it.
//
// The PAGES are deliberately not exported: each surface globs its own
// `<face>/Pages/**/*.tsx` and resolves them by component key, so an export here
// would be a second way to reach the same component. Types are what another
// surface can reuse.
export * from "./shared/messaging/types";
