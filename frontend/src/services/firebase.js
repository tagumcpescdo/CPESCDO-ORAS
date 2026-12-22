const config = {
  apiKey: import.meta.env.VITE_FIREBASE_API_KEY,
  authDomain: import.meta.env.VITE_FIREBASE_AUTH_DOMAIN,
  projectId: import.meta.env.VITE_FIREBASE_PROJECT_ID,
  storageBucket: import.meta.env.VITE_FIREBASE_STORAGE_BUCKET,
  messagingSenderId: import.meta.env.VITE_FIREBASE_MESSAGING_SENDER_ID,
  appId: import.meta.env.VITE_FIREBASE_APP_ID,
}

export async function beginGoogleSignIn() {
  if (Object.values(config).some((value) => !value)) {
    throw new Error('Google sign-in is not configured. Add the Firebase web app settings to frontend/.env.')
  }
  const [{ getApp, getApps, initializeApp }, { getAuth, GoogleAuthProvider, signInWithPopup }] = await Promise.all([
    import('@firebase/app'),
    import('@firebase/auth'),
  ])
  const app = getApps().length ? getApp() : initializeApp(config)
  const auth = getAuth(app)
  const provider = new GoogleAuthProvider()
  provider.addScope('email')
  provider.setCustomParameters({ prompt: 'consent select_account' })
  const result = await signInWithPopup(auth, provider)
  const credential = GoogleAuthProvider.credentialFromResult(result)
  if (!credential?.accessToken) {
    throw new Error('Google did not provide an access token. Please try signing in again.')
  }
  return {
    idToken: await result.user.getIdToken(),
    googleAccessToken: credential.accessToken,
  }
}
