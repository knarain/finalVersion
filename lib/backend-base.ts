// Use the existing PHP mount only on verified hosts for the matching build.
// Static generation and local previews retain the configured absolute URL.
const configured = process.env.NEXT_PUBLIC_API_BASE_URL?.replace(/\/+$/, "")
const origin = typeof window === "undefined" ? undefined : window.location.origin
const production = "https://rashmiphotography.com"
const www = "https://www.rashmiphotography.com"
const staging = "https://stg.rashmiphotography.com"

const sameEnvironment =
  ((origin === production || origin === www) &&
    (configured === production + "/backend" || configured === www + "/backend")) ||
  (origin === staging && configured === staging + "/backend")

export const backendBase = sameEnvironment ? "/backend" : configured
