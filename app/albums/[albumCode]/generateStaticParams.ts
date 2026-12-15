// Export one internal shell. The address bar supplies the real album code.
export function generateStaticParams() {
  return [{ albumCode: "viewer-shell" }]
}
