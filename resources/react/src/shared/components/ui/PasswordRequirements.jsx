import { Check, Circle } from "lucide-react";
import {
  PASSWORD_HINT,
  PASSWORD_RULES,
} from "@/shared/utils/passwordPolicy";

/**
 * Checklist syarat password. Ditampilkan di bawah input password agar
 * pengguna tahu kombinasi yang wajib dipenuhi sebelum submit.
 */
export function PasswordRequirements({ value = "", className = "" }) {
  const password = String(value ?? "");

  return (
    <div className={className}>
      <p className="text-xs font-semibold text-slate-500">{PASSWORD_HINT}</p>
      <ul className="mt-2 grid gap-1 text-xs">
        {PASSWORD_RULES.map((rule) => {
          const met = rule.test(password);

          return (
            <li
              key={rule.key}
              className={`flex items-center gap-1.5 font-semibold ${
                met ? "text-emerald-600" : "text-slate-400"
              }`}
            >
              {met ? <Check size={13} /> : <Circle size={9} />}
              {rule.label}
            </li>
          );
        })}
      </ul>
    </div>
  );
}
