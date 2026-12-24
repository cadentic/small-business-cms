import React from 'react';

/**
 * Drop-in replacement for the unmaintained react-progressbar package
 * (same props and markup), so it no longer pulls in React 15.
 */
export default function Progress({ color = '#0BD318', completed = 0, animation = 200, height = 10, className, children, ...rest }) {
    const style = {
        backgroundColor: color,
        width: `${Math.max(0, Math.min(100, Number(completed) || 0))}%`,
        transition: `width ${animation}ms`,
        height,
    };

    return (
        <div className={className || 'progressbar-container'} {...rest}>
            <div className="progressbar-progress" style={style}>{children}</div>
        </div>
    );
}
