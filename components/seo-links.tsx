import pages from "@/lib/seo-pages.json"

function linkLabel(heading: string) {
  return heading.replace(/(?: in| for) Hyderabad(?: Weddings)?$/, "")
}

export function SeoLinks({compact = false}: {compact?: boolean}) {
  if (compact) return <details className="footer-resources">
    <summary>Explore photography services &amp; guides</summary>
    <nav className="seo-footer-links" aria-label="Photography resources">
      {pages.map(page => <a key={page.slug} href={"/" + page.slug + "/"} aria-label={page.h1}>{linkLabel(page.h1)}</a>)}
    </nav>
  </details>
  return <section className="chapter seo-resources" aria-label="Photography resources">
    {["Services", "Guides"].map(group => <div key={group}>
      <span className="eyebrow">{group === "Services" ? "Find your coverage" : "Plan your celebration"}</span>
      <h2>Photography {group}</h2>
      <nav aria-label={group} className="seo-links">
        {pages.filter(page => page.group === group).map(page =>
          <a key={page.slug} href={"/" + page.slug + "/"} aria-label={page.h1}>{linkLabel(page.h1)}<span aria-hidden="true"> &#8599;</span></a>)}
      </nav>
    </div>)}
  </section>
}
