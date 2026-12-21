import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

import { decryptText, encryptText } from '@/features/chat/lib/crypto.js'

const rootPath = resolve(dirname(fileURLToPath(import.meta.url)), '../../..')

describe('chat crypto transport', () => {
    it('uses canonical message text without bundled frontend secrets', () => {
        const payload = JSON.stringify({
            kind: 'kiberone.chat.message.v1',
            text: 'hello'
        })

        expect(encryptText(payload)).toBe(payload)
        expect(decryptText(payload)).toBe(payload)
    })

    it('does not ship legacy CryptoJS AES or VITE chat encryption keys', () => {
        const cryptoSource = readFileSync(
            resolve(rootPath, 'src/features/chat/lib/crypto.js'),
            'utf-8'
        )
        const envPath = resolve(rootPath, '.env')
        const localEnv = existsSync(envPath) ? readFileSync(envPath, 'utf-8') : ''
        const packageJson = readFileSync(resolve(rootPath, 'package.json'), 'utf-8')

        expect(cryptoSource).not.toContain('CryptoJS')
        expect(cryptoSource).not.toContain('crypto-js')
        expect(cryptoSource).not.toContain('VITE_CHAT_MESSAGE_ENCRYPTION_KEY')
        expect(localEnv).not.toContain('VITE_CHAT_MESSAGE_ENCRYPTION_KEY')
        expect(packageJson).not.toContain('crypto-js')
    })
})
