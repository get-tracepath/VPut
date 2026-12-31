const seatCount = document.getElementById("seatCount");
function updateSeatPrice() {
    const fare = seatCount.selectedOptions[0]?.dataset;
    document.getElementById("seatPrice").textContent = fare?.price ?? "—";
    document.getElementById("groupPrice").textContent = fare?.group || "";
    document.getElementById("seatRounding").textContent = fare?.rounded === "1" ? " · максимум" : "";
}
seatCount.addEventListener("change", updateSeatPrice);
updateSeatPrice();
