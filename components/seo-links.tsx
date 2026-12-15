import pages from "@/lib/seo-pages.json"

export function SeoLinks({compact = false}: {compact?: boolean}) {
  if (compact) return <nav className="seo-footer-links" aria-label="Photography resources">
    {pages.map(page => <a key={page.slug} href={"/" + page.slug + "/"}>{page.h1}</a>)}
  </nav>
  return <section className="chapter seo-resources" aria-label="Photography resources">
    {["Services", "Guides"].map(group => <div key={group}>
      <h2>Photography {group}</h2>
      <nav aria-label={group} className="seo-links">
        {pages.filter(page => page.group === group).map(page =>
          <a className="ink" key={page.slug} href={"/" + page.slug + "/"}>{page.h1}</a>)}
      </nav>
    </div>)}
  </section>
}
