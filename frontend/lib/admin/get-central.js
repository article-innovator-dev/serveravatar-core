import { cache } from "react";
import { read } from "@/lib/api/read";
import { centralStatusResponseSchema } from "@/lib/schemas/central";

export const getCentralStatus = cache(function getCentralStatus() {
  return read("/central/status", centralStatusResponseSchema);
});
