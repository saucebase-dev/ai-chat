/** Whether a link in a reply points at this app, so it needs no "leaving the site" warning. */
export function isOwnLink(
    url: string,
    origin: string = window.location.origin,
): boolean {
    try {
        return new URL(url, origin).origin === origin;
    } catch {
        return false;
    }
}
