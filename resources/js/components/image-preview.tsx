import { useLayoutEffect, useRef, type ComponentProps } from 'react';

// Shows a chosen file before it's uploaded, or the image at src when there is none.
export function ImagePreview({
    file,
    src,
    alt,
    ...props
}: Omit<ComponentProps<'img'>, 'src' | 'alt' | 'ref'> & { file: File | null; src: string | null; alt: string }) {
    const image = useRef<HTMLImageElement>(null);

    // The browser keeps the file in memory until its URL is revoked, so the URL lives only as long as it's shown.
    useLayoutEffect(() => {
        if (!file || !image.current) {
            return;
        }

        const url = URL.createObjectURL(file);
        image.current.src = url;

        return () => URL.revokeObjectURL(url);
    }, [file]);

    return <img ref={image} src={file ? undefined : (src ?? undefined)} alt={alt} {...props} />;
}
