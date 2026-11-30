import { memo } from "react";
import { FormEditorTabs } from "@/shared/components/crud/FormEditorTabs";

const TABS = [
  { id: "general", label: "Umum", icon: "description" },
  { id: "variant", label: "Variant", icon: "tune" },
  { id: "images", label: "Gambar", icon: "image" },
  { id: "stock", label: "Stok", icon: "inventory_2" },
  { id: "costing", label: "HPP & Harga Jual", icon: "calculate" },
  { id: "review", label: "Ulasan", icon: "rate_review" },
];

export const ProductEditorTabs = memo(function ProductEditorTabs({ activeTab, onChange, errorTabs = [] }) {
  return <FormEditorTabs tabs={TABS} activeTab={activeTab} onChange={onChange} errorTabs={errorTabs} />;
});
