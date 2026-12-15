import { execFileSync } from 'node:child_process'
import process from 'node:process'

const defaultPorts = [5180]
const ports = process.argv
    .slice(2)
    .map(Number)
    .filter((port) => Number.isInteger(port) && port > 0)
const targetPorts = ports.length > 0 ? ports : defaultPorts

const findPidsOnPort = (port) => {
    if (process.platform === 'win32') {
        const output = execFileSync('netstat', ['-ano', '-p', 'TCP'], { encoding: 'utf8' })
        const pattern = new RegExp(
            `^\\s*TCP\\s+\\S+:${port}\\s+\\S+\\s+LISTENING\\s+(\\d+)`,
            'gmu'
        )
        return [...output.matchAll(pattern)].map((match) => Number(match[1]))
    }

    try {
        const output = execFileSync('lsof', ['-ti', `tcp:${port}`, '-sTCP:LISTEN'], {
            encoding: 'utf8'
        })
        return output
            .split(/\s+/u)
            .filter(Boolean)
            .map(Number)
    } catch {
        return []
    }
}

const killPid = (pid) => {
    if (process.platform === 'win32') {
        execFileSync('taskkill', ['/PID', String(pid), '/T', '/F'], { stdio: 'ignore' })
        return
    }
    process.kill(pid, 'SIGKILL')
}

const killed = new Set()

for (const port of targetPorts) {
    const pids = new Set(
        findPidsOnPort(port).filter((pid) => pid > 0 && pid !== process.pid)
    )
    for (const pid of pids) {
        if (killed.has(pid)) continue
        try {
            killPid(pid)
            killed.add(pid)
            console.log(`Killed PID ${pid} on port ${port}`)
        } catch (error) {
            console.error(`Failed to kill PID ${pid} on port ${port}: ${error.message}`)
        }
    }
}

if (killed.size === 0) {
    console.log(`No processes listening on port(s): ${targetPorts.join(', ')}`)
}
