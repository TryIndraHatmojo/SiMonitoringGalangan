import { Link } from '@inertiajs/react';
import { Ship } from 'lucide-react';
import { home } from '@/routes';

export default function GalanganBrand() {
    return (
        <Link className="brand" href={home()}>
            <span className="brand-mark" aria-hidden="true">
                <Ship className="size-6" />
            </span>
            <span>
                Sigma<span className="brand-accent">Pro</span>
            </span>
        </Link>
    );
}
