/**
 * @deprecated Gunakan `CloudflareTurnstile` dari "./CloudflareTurnstile".
 * File ini hanya dipertahankan agar import lama tidak pecah.
 */
import { forwardRef } from "react";
import { CloudflareTurnstile } from "./CloudflareTurnstile";
import type {
  CloudflareTurnstileHandle,
  CloudflareTurnstileProps,
} from "./CloudflareTurnstile";

export interface TurnstileProps
  extends Omit<CloudflareTurnstileProps, "onSuccess" | "onError" | "onExpired"> {
  onVerify: (token: string) => void;
  onError?: () => void;
  onExpire?: () => void;
  tabIndex?: number;
}

export const Turnstile = forwardRef<
  CloudflareTurnstileHandle,
  TurnstileProps
>(function Turnstile({ onVerify, onError, onExpire, tabIndex: _tabIndex, ...rest }, ref) {
  return (
    <CloudflareTurnstile
      ref={ref}
      {...rest}
      onSuccess={onVerify}
      onError={() => onError?.()}
      onExpired={() => onExpire?.()}
    />
  );
});
