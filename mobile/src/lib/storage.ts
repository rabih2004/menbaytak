import * as SecureStore from "expo-secure-store";

/** Tokens live in the OS keychain / keystore, never in plain storage. */
const KEYS = { access: "mb_access", refresh: "mb_refresh", device: "mb_device", locale: "mb_locale" } as const;

export type Tokens = { access_token: string; refresh_token: string; expires_in: number };

export const storage = {
  async tokens(): Promise<{ access: string | null; refresh: string | null }> {
    const [access, refresh] = await Promise.all([SecureStore.getItemAsync(KEYS.access), SecureStore.getItemAsync(KEYS.refresh)]);
    return { access, refresh };
  },

  async saveTokens(t: Tokens) {
    // Readable after first unlock so the driver's background location task can authenticate
    const opts = { keychainAccessible: SecureStore.AFTER_FIRST_UNLOCK };
    await Promise.all([SecureStore.setItemAsync(KEYS.access, t.access_token, opts), SecureStore.setItemAsync(KEYS.refresh, t.refresh_token, opts)]);
  },

  async clearTokens() {
    await Promise.all([SecureStore.deleteItemAsync(KEYS.access), SecureStore.deleteItemAsync(KEYS.refresh)]);
  },

  /** Stable per-install id used to bind refresh tokens and push tokens to this phone. */
  async deviceId(): Promise<string> {
    let id = await SecureStore.getItemAsync(KEYS.device);
    if (!id) {
      id = `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}-${Math.random().toString(36).slice(2)}`;
      await SecureStore.setItemAsync(KEYS.device, id);
    }
    return id;
  },

  locale: () => SecureStore.getItemAsync(KEYS.locale),
  setLocale: (l: string) => SecureStore.setItemAsync(KEYS.locale, l),
};
