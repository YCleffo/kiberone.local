import { createQrMatrix, createQrPath, getQrViewBox } from './qr.js';

const host = document.getElementById('loginLinkQr');
if (host && !host.querySelector('svg')) {
    try {
        const matrix = createQrMatrix(host.dataset.qrValue || ' ');
        const size = matrix.length;
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', getQrViewBox(size));
        svg.setAttribute('shape-rendering', 'crispEdges');
        svg.setAttribute('aria-hidden', 'true');
        const bg = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
        bg.setAttribute('x', String(-4));
        bg.setAttribute('y', String(-4));
        bg.setAttribute('width', String(size + 8));
        bg.setAttribute('height', String(size + 8));
        bg.setAttribute('fill', '#ffffff');
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', createQrPath(matrix));
        path.setAttribute('fill', '#000000');
        svg.append(bg, path);
        host.appendChild(svg);
    } catch (error) {
        host.textContent = 'Не удалось построить QR-код';
        host.classList.add('login-link-qr--error');
    }
}