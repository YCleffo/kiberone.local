const env = import.meta.env

export const sharedHosting =
    env.VITE_SHARED_HOSTING === 'true' ||
    (env.PROD && env.VITE_SHARED_HOSTING !== 'false' && !env.VITE_API_BASE_URL)
