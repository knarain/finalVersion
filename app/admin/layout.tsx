import AdminShell from "@/components/admin-shell"
import "./admin.css"

export const metadata = {
  title: "Rashmi Photography Admin",
  robots: { index: false, follow: false, googleBot: { index: false, follow: false } },
}

export default function AdminLayout({ children }: { children: React.ReactNode }) {
  return <AdminShell>{children}</AdminShell>
}
