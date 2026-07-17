import { ImgHTMLAttributes } from 'react';

export default function ApplicationLogo(props: ImgHTMLAttributes<HTMLImageElement>) {
    return <img {...props} src="/brand/kobiza-icon.png" alt="Kobiza" onError={(event) => { event.currentTarget.style.visibility = 'hidden'; }} />;
}
