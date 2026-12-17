import {GallerySettings} from "@/components/gallery-settings"

export const metadata={title:"Gallery Settings | Rashmi Photography"}

export default function GallerySettingsPage(){
  return <div className="settings-view">
    <h1>Gallery Settings</h1>
    <p>Configure album pagination and the photography enquiry banner.</p>
    <section className="account-panel mt-6"><GallerySettings/></section>
  </div>
}
