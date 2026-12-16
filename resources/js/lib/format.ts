export const fmtINR = (minor: number): string => {
    const sign = minor < 0 ? '-' : '';
    const abs = (Math.abs(minor) / 100).toFixed(2);
    const [intPart, dec] = abs.split('.');
    const formatted =
        intPart.length > 3
            ? intPart.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',') + ',' + intPart.slice(-3)
            : intPart;
    return `${sign}₹${formatted}.${dec}`;
};

export const buildWhatsAppShareUrl = (phone: string | null | undefined, message: string): string => {
    const digits = (phone || '').replace(/\D/g, '');
    const target = digits.length === 10 ? `91${digits}` : digits;
    const encoded = encodeURIComponent(message);
    return target ? `https://wa.me/${target}?text=${encoded}` : `https://wa.me/?text=${encoded}`;
};
