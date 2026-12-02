import { type ClassValue, clsx } from "clsx";
import { twMerge } from "tailwind-merge";

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function formatRupiahKpi(value: number): string {
    const rounded = Math.round(Number.isFinite(value) ? value : 0);
    const abs = Math.abs(rounded);

    if (abs >= 1_000_000_000_000_000) {
        return `Rp ${(rounded / 1_000_000_000_000_000).toLocaleString('id-ID', { maximumFractionDigits: 2 })} Kd`;
    }
    if (abs >= 1_000_000_000_000) {
        return `Rp ${(rounded / 1_000_000_000_000).toLocaleString('id-ID', { maximumFractionDigits: 2 })} T`;
    }
    if (abs >= 1_000_000_000) {
        return `Rp ${(rounded / 1_000_000_000).toLocaleString('id-ID', { maximumFractionDigits: 2 })} M`;
    }

    return `Rp ${rounded.toLocaleString('id-ID')}`;
}

export function formatAxisRupiah(value: number): string {
    const safe = Number.isFinite(value) ? value : 0;
    const abs = Math.abs(safe);

    if (abs >= 1_000_000_000_000_000) {
        return `${(safe / 1_000_000_000_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })}Kd`;
    }
    if (abs >= 1_000_000_000_000) {
        return `${(safe / 1_000_000_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })}T`;
    }
    if (abs >= 1_000_000_000) {
        return `${(safe / 1_000_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })}M`;
    }
    if (abs >= 1_000_000) {
        return `${(safe / 1_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })}Jt`;
    }
    if (abs >= 1_000) {
        return `${(safe / 1_000).toLocaleString('id-ID', { maximumFractionDigits: 0 })}rb`;
    }

    return String(Math.round(safe));
}

export function truncateChartLabel(label: string, maxLength = 14): string {
    if (!label) return '-';
    return label.length > maxLength ? `${label.slice(0, maxLength - 1)}…` : label;
}
