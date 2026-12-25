import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ImagePreview } from '@/components/image-preview';

const revokeObjectURL = vi.fn<(url: string) => void>();

function preview(file: File | null) {
    return <ImagePreview file={file} src="/saved.webp" alt="Preview" />;
}

function shownImage(): string | null {
    return screen.getByAltText('Preview').getAttribute('src');
}

describe('ImagePreview', () => {
    beforeEach(() => {
        // jsdom has no object URLs.
        URL.createObjectURL = (file) => `blob:${(file as File).name}`;
        URL.revokeObjectURL = revokeObjectURL;
    });

    afterEach(() => {
        cleanup();
        revokeObjectURL.mockReset();
    });

    it('shows each chosen file, then the saved image again once the file is dropped', () => {
        const { rerender } = render(preview(null));
        expect(shownImage()).toBe('/saved.webp');

        rerender(preview(new File([], 'first.png')));
        expect(shownImage()).toBe('blob:first.png');

        rerender(preview(new File([], 'second.png')));
        expect(shownImage()).toBe('blob:second.png');

        rerender(preview(null));
        expect(shownImage()).toBe('/saved.webp');
        expect(revokeObjectURL.mock.calls).toEqual([['blob:first.png'], ['blob:second.png']]);
    });
});
