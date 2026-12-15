import { describe, expect, it } from 'vitest'
import {
    buildCredentialQrValue,
    defaultExportFilename,
    formatCredentialsForCopy,
    normalizeCredentials,
    normalizeImportResult,
    parseFilenameFromContentDisposition
} from '@/features/staff/lib/bulkHelpers.js'

describe('bulkHelpers', () => {
    it('parses filename from content-disposition header', () => {
        expect(parseFilenameFromContentDisposition('attachment; filename="students.csv"')).toBe(
            'students.csv'
        )
        expect(
            parseFilenameFromContentDisposition(
                "attachment; filename*=UTF-8''%D1%83%D1%87%D0%B5%D0%BD%D0%B8%D0%BA%D0%B8.csv"
            )
        ).toBe('ученики.csv')
        expect(parseFilenameFromContentDisposition('', 'fallback.csv')).toBe('fallback.csv')
        expect(
            parseFilenameFromContentDisposition(
                'attachment; filename="students-20261214-120000.xlsx"'
            )
        ).toBe('students-20261214-120000.xlsx')
    })

    it('builds fallback export filenames for csv and xlsx', () => {
        expect(defaultExportFilename('students', 'csv')).toBe('students.csv')
        expect(defaultExportFilename('students', 'XLSX')).toBe('students.xlsx')
        expect(defaultExportFilename('groups', 'xlsx')).toBe('groups.xlsx')
        expect(defaultExportFilename('groups')).toBe('groups.csv')
        expect(defaultExportFilename('unknown', 'pdf')).toBe('students.csv')
    })

    it('normalizes credentials from various response shapes', () => {
        const fromArray = normalizeCredentials({
            success: true,
            data: [
                {
                    id: 1,
                    full_name: 'Иван Иванов',
                    email: 'ivan@example.com',
                    group: { name: 'Python-1' },
                    tempPassword: 'Abc12345'
                }
            ]
        })
        expect(fromArray).toEqual([
            {
                id: 1,
                email: 'ivan@example.com',
                fullName: 'Иван Иванов',
                group: 'Python-1',
                tempPassword: 'Abc12345'
            }
        ])

        const fromCredentialsKey = normalizeCredentials({
            data: {
                credentials: [
                    {
                        student_id: 2,
                        login: 'petr@example.com',
                        first_name: 'Пётр',
                        last_name: 'Петров',
                        group_name: 'Python-2',
                        temp_password: 'Zyx98765'
                    }
                ]
            }
        })
        expect(fromCredentialsKey[0].email).toBe('petr@example.com')
        expect(fromCredentialsKey[0].fullName).toBe('Пётр Петров')
        expect(fromCredentialsKey[0].tempPassword).toBe('Zyx98765')
    })

    it('normalizes dry-run import preview and errors', () => {
        const result = normalizeImportResult({
            success: true,
            data: {
                dry_run: true,
                message: 'Проверка завершена',
                summary: { total: 2, valid: 1, invalid: 1, created: 1, updated: 0 },
                rows: [{ full_name: 'Иван', email: 'ivan@example.com' }],
                errors: [{ row: 2, message: 'Некорректный email' }]
            }
        })
        expect(result.isPreview).toBe(true)
        expect(result.rows).toHaveLength(1)
        expect(result.errors).toEqual(['Строка 2: Некорректный email'])
        expect(result.summary.valid).toBe(1)
        expect(result.summary.created).toBe(1)
        expect(result.hasResult).toBe(true)
    })

    it('supports backend summary.errors and would_create preview fields', () => {
        const preview = normalizeImportResult({
            success: true,
            data: {
                dry_run: true,
                summary: {
                    total: 3,
                    created: 0,
                    updated: 0,
                    skipped: 1,
                    failed: 1,
                    would_create: 2,
                    would_update: 0,
                    errors: [{ row: 3, message: 'Дубликат email' }]
                },
                credentials: []
            }
        })
        expect(preview.isPreview).toBe(true)
        expect(preview.summary.created).toBe(2)
        expect(preview.errors).toEqual(['Строка 3: Дубликат email'])
        expect(preview.summary.failed).toBe(1)

        const reset = normalizeCredentials({
            success: true,
            data: {
                rows: [
                    {
                        id: 5,
                        email: 'student@example.com',
                        full_name: 'Ученик Пять',
                        group: 'Python-1',
                        tempPassword: 'Pass12345'
                    }
                ],
                count: 1,
                message: 'Пароли сброшены.'
            }
        })
        expect(reset).toHaveLength(1)
        expect(reset[0].group).toBe('Python-1')
        expect(reset[0].tempPassword).toBe('Pass12345')
    })

    it('formats credentials for copy and QR value', () => {
        const list = [
            {
                fullName: 'Иван Иванов',
                email: 'ivan@example.com',
                group: 'Python-1',
                tempPassword: 'Abc12345'
            }
        ]
        const text = formatCredentialsForCopy(list)
        expect(text).toContain('Иван Иванов')
        expect(text).toContain('ivan@example.com')
        expect(text).toContain('Abc12345')
        expect(buildCredentialQrValue(list[0])).toContain('Логин: ivan@example.com')
        expect(buildCredentialQrValue(list[0])).toContain('Пароль: Abc12345')
    })
})
