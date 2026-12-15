"use client"

export default function AdminError({reset}: {reset:()=>void}) {
  return <section role="alert">
    <h1>This section could not load</h1>
    <button className="underline" onClick={reset}>Try again</button>
  </section>
}
