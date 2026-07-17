import { ButtonHTMLAttributes } from 'react';

export default function PrimaryButton({
    className = '',
    disabled,
    children,
    ...props
}: ButtonHTMLAttributes<HTMLButtonElement>) {
    return (
        <button
            {...props}
            className={
                `inline-flex items-center justify-center rounded-xl border border-transparent bg-[#FE6207] px-5 py-3 text-sm font-semibold text-white shadow-sm transition duration-150 ease-in-out hover:bg-[#E85600] focus:outline-none focus:ring-2 focus:ring-[#FE6207] focus:ring-offset-2 active:bg-[#C84600] ${
                    disabled && 'opacity-25'
                } ` + className
            }
            disabled={disabled}
        >
            {children}
        </button>
    );
}
