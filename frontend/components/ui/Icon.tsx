interface IconProps {
  /** Material Symbols name (Apache 2.0), already loaded in app/layout.tsx */
  name: string;
  filled?: boolean;
  className?: string;
}

export function Icon({ name, filled = false, className = "" }: IconProps) {
  return (
    <span
      aria-hidden="true"
      className={`material-symbols-outlined shrink-0 select-none ${className}`}
      style={{
        fontSize: "1.25em",
        lineHeight: 1,
        verticalAlign: "-0.2em",
        fontVariationSettings: filled ? "'FILL' 1" : undefined,
      }}
    >
      {name}
    </span>
  );
}
