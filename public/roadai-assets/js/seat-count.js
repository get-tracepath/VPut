const seatCount = document.getElementById("seatCount");
function updateSeatPrice() {
    document.getElementById("seatPrice").textContent = seatCount.selectedOptions[0]?.dataset.price ?? "—";
}
seatCount.addEventListener("change", updateSeatPrice);
updateSeatPrice();
