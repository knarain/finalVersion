import { backendBase } from "@/lib/backend-base"
// admin-service.ts
export const adminService = {
  login: async (email: string, password: string) => {
    // existing login logic
  },

  uploadImages: async (albumId: number, imageFiles: FileList, captions: string[], token: string) => {
    const images = await Promise.all(Array.from(imageFiles, file =>
      new Promise<string>((resolve, reject) => {
        const reader = new FileReader()
        reader.onload = () => resolve(String(reader.result))
        reader.onerror = () => reject(reader.error)
        reader.readAsDataURL(file)
      })
    ))
    const res = await fetch(`${backendBase}/api/admin/albums/${albumId}/images`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ images, captions }),
    });

    return res.json();
  },

  // ✅ Add this method
  getAlbumImages: async (albumId: number, token: string) => {
    const res = await fetch(`${backendBase}/api/admin/albums/${albumId}/images`, {
      headers: { Authorization: `Bearer ${token}` },
    });

    // ✅ PHP returns { success: true, data: [...] }
    return res.json(); 
  },
};
