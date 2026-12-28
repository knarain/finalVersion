import {CookieSettingsLink} from "@/components/cookie-settings"
import {seo} from "@/lib/seo"

export const metadata=seo("/cookie-policy/","Cookie Policy | Rashmi Photography","How Rashmi Photography uses cookies and browser storage for sign-in, album access and website preferences.")

export default function CookiePolicy(){
  return <main className="cookie-policy">
    <a href="/">Back to Rashmi Photography</a>
    <h1>Cookie Policy</h1>
    <p>This page describes storage used by the website frontend. Our hosting provider and PHP backend may also use operational cookies; their complete server-side inventory has not been verified here.</p>
    <h2>Sign-in and album access</h2>
    <p>Staff sign-in uses a bearer session stored in local storage, with a default server-enforced lifetime of eight hours. Sign-out, revocation and security changes can end it sooner. Menu information is also kept in local storage; it does not grant server permissions. Protected album access is stored in your browser so the album can validate its existing access session. Rejecting or clearing authentication storage can sign you out or require album authentication again.</p>
    <h2>Preferences and updates</h2>
    <p>Browser storage may remember sidebar state and communicate photo updates between tabs. Your album sort and grid choices are kept in the page URL. This notice stores only its acknowledgement under rashmi-cookie-notice-v1 until you clear it.</p>
    <h2>Optional tracking</h2>
    <p>No analytics or advertising tracking scripts are currently integrated into this frontend. There are no optional tracking categories to accept or reject. Essential website functions remain active when this notice is dismissed.</p>
    <h2>Your controls</h2>
    <p>You can reopen Cookie Settings below. You can remove cookies and local storage through your browser settings. Clearing them may remove your login, protected album session and preferences.</p>
    <CookieSettingsLink/>
    <h2>External links</h2>
    <p>WhatsApp, social media and other external websites apply their own storage practices when you follow their links.</p>
    <p><a href="/privacy-policy/">Privacy Policy</a></p>
    <h2>Contact</h2>
    <p>For questions, email <a href="mailto:contactus@rashmiphotography.com">contactus@rashmiphotography.com</a>.</p>
  </main>
}
