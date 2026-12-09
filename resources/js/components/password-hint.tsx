/** Matches Password::defaults() in AppServiceProvider. */
export default function PasswordHint({ id }: { id: string }) {
    return (
        <p id={id} className="text-xs text-muted-foreground">
            At least 12 characters, with upper- and lowercase letters, a number,
            and a symbol.
        </p>
    );
}
