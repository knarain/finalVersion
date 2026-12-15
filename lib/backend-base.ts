// Production serves both hostnames, but credentialed requests must stay same-origin.
// Keep the configured host for static generation, local previews and staging.
const configured = process.env.NEXT_PUBLIC_API_BASE_URL
export const backendBase =
  configured === "https://rashmiphotography.com/backend" &&
  typeof window !== "undefined" &&
  window.location.origin === "https://www.rashmiphotography.com"
    ? window.location.origin + "/backend"
    : configured
