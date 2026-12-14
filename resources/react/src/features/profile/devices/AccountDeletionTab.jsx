import { useCallback, useState } from "react";
import { useMutation } from "@tanstack/react-query";
import { AlertTriangle, Loader2, Trash2, X } from "lucide-react";
import { requestAccountDeletionOtp, deleteAccount, resendAccountDeletionOtp } from "./accountDeletionService";
import OtpVerifyDialog from "@/core/engine/OtpVerifyDialog";
import { toastSuccess } from "@/shared/utils/userFeedback";

const CONSEQUENCES = [
  "Akun dinonaktifkan dan tidak bisa dipakai lagi",
  "Profil, alamat, dan preferensi dihapus",
  "Semua sesi login di setiap perangkat keluar",
  "Koneksi Google OAuth diputus",
  "Data transaksi yang wajib disimpan hukum dianonimkan",
];

export default function AccountDeletionTab({ navigate }) {
  const [showOtp, setShowOtp] = useState(false);
  const [otpSent, setOtpSent] = useState(false);
  const [error, setError] = useState("");

  const requestOtpMutation = useMutation({
    mutationFn: requestAccountDeletionOtp,
    onSuccess: () => {
      setShowOtp(true);
      setOtpSent(true);
      setError("");
    },
    onError: (err) => {
      setError(err.message || "Gagal mengirim kode verifikasi.");
    },
  });

  const resendOtpMutation = useMutation({
    mutationFn: resendAccountDeletionOtp,
    onSuccess: () => {
      setOtpSent(true);
      setError("");
      toastSuccess("Verifikasi", "Kode verifikasi baru telah dikirim.");
    },
    onError: (err) => {
      setError(err.message || "Gagal mengirim ulang kode verifikasi.");
    },
  });

  const handleVerify = useCallback(
    async (code) => {
      setError("");
      try {
        await deleteAccount(code);
        toastSuccess("Akun", "Akun berhasil dihapus secara permanen.");

        localStorage.clear();
        sessionStorage.clear();

        if (navigate) {
          navigate("/", { replace: true });
        } else if (window.close) {
          window.close();
        }
      } catch (err) {
        setError(err.message || "Kode verifikasi salah atau sudah kedaluwarsa.");
      }
    },
    [navigate],
  );

  const handleRequestOtp = useCallback(() => {
    if (!showOtp) {
      requestOtpMutation.mutate();
    } else {
      resendOtpMutation.mutate();
    }
  }, [showOtp, requestOtpMutation, resendOtpMutation]);

  const pending = requestOtpMutation.isPending || resendOtpMutation.isPending;

  return (
    <div className="w-full max-w-2xl">
      <div className="rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
        <div className="flex items-start gap-3">
          <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-600">
            <Trash2 size={18} />
          </span>
          <div className="min-w-0">
            <h2 className="text-base font-semibold text-slate-950">Hapus akun permanen</h2>
            <p className="mt-1 text-sm leading-6 text-slate-500">
              Tindakan ini tidak bisa dibatalkan. Pastikan kamu memahami dampaknya
              sebelum melanjutkan.
            </p>
          </div>
        </div>

        <ul className="mt-4 space-y-1.5 border-t border-slate-100 pt-4">
          {CONSEQUENCES.map((item) => (
            <li key={item} className="flex items-start gap-2 text-sm text-slate-600">
              <AlertTriangle size={14} className="mt-0.5 shrink-0 text-red-400" />
              <span>{item}</span>
            </li>
          ))}
        </ul>

        <div className="mt-5 border-t border-slate-100 pt-4">
          {!showOtp ? (
            <button
              type="button"
              onClick={handleRequestOtp}
              disabled={pending}
              className="inline-flex h-10 items-center gap-2 rounded-lg bg-red-600 px-4 text-sm font-semibold text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-60"
            >
              {pending ? <Loader2 size={16} className="animate-spin" /> : <Trash2 size={16} />}
              {pending ? "Mengirim kode..." : "Kirim kode verifikasi"}
            </button>
          ) : (
            <div className="space-y-3">
              <OtpVerifyDialog
                open={showOtp}
                onClose={() => {
                  setShowOtp(false);
                  setOtpSent(false);
                  setError("");
                }}
                title="Konfirmasi Hapus Akun"
                description="Masukkan kode verifikasi 6 digit yang dikirim ke email Anda untuk menghapus akun secara permanen."
                onVerify={handleVerify}
                onVerified={() => {
                  setShowOtp(false);
                  setOtpSent(false);
                }}
                verifiedMessage="Akun berhasil dihapus secara permanen."
                purpose="delete_account"
                expiresInMinutes={5}
              />
              {otpSent ? (
                <button
                  type="button"
                  onClick={handleRequestOtp}
                  disabled={resendOtpMutation.isPending}
                  className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 transition hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-60"
                >
                  <X size={12} />
                  Kirim ulang kode
                </button>
              ) : null}
            </div>
          )}

          {error ? (
            <p className="mt-2 text-sm font-semibold text-red-600">{error}</p>
          ) : null}
        </div>
      </div>
    </div>
  );
}
